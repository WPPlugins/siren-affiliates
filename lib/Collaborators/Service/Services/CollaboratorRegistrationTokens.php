<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Exceptions\InvalidRegistrationTokenException;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * Issues and resolves the token a collaborator invite email carries.
 *
 * The token is what proves the person setting a password controls the mailbox
 * the merchant invited. Without it, anyone who knew a collaborator's address
 * could register under it and claim that collaborator's record.
 *
 * It is a signed token rather than a stored one: it names the org, the
 * collaborator, and a fingerprint of the address the invite was sent to, and it
 * expires after a week. Changing the collaborator's email voids every token
 * already sent, since the fingerprint no longer matches.
 *
 * A token works once. Registering with it, or adding its collaborator to an
 * existing account, spends it ({@see \Siren\Users\Service\Services\SingleUseTokens}),
 * so it can't link a second account later, even after the first unlinks. Every
 * link or unlink of the collaborator also retires every copy signed before it
 * ({@see \Siren\Users\Service\Services\InviteFloors}).
 *
 * @see \Siren\Users\Service\Rest\Register
 */
class CollaboratorRegistrationTokens
{
    /** Marks the token's purpose, so no other token signed with the same secret can stand in for it. */
    public const ACTION = 'register-collaborator';

    /** The kind under which a used invite is recorded as spent. */
    public const SPENT_KIND = 'collaborator-invite';

    /** How long a token works. A week, the same window an org invitation gets. */
    public const LIFETIME_DAYS = 7;

    private const EXPIRY_SECONDS = self::LIFETIME_DAYS * 86400;

    public function __construct(
        protected JwtService $jwt,
        protected CollaboratorDatastore $collaborators,
        protected TenantContextProvider $tenantContext,
    ) {
    }

    /**
     * Issues a token for a collaborator in the current org.
     */
    public function issue(Collaborator $collaborator): string
    {
        $now = time();

        return $this->jwt->encodeJwt([
            'action' => self::ACTION,
            'orgId' => $this->tenantContext->getOrgId(),
            'sub' => $collaborator->getId(),
            'emailHash' => $this->fingerprint((string) $collaborator->getEmail()),
            'iat' => $now,
            'exp' => $now + self::EXPIRY_SECONDS,
        ]);
    }

    /**
     * Resolves a presented token to the collaborator it was issued for, and
     * points the tenant context at that collaborator's org.
     *
     * @return array{orgId: int, collaborator: Collaborator, expiresAt: int, issuedAt: int}
     * @throws InvalidRegistrationTokenException
     * @throws DatastoreErrorException
     */
    public function resolve(string $rawToken): array
    {
        try {
            $payload = $this->jwt->decodeJwt($rawToken);
        } catch (JwtException $e) {
            throw new InvalidRegistrationTokenException();
        }

        $orgId = (int) ($payload['orgId'] ?? 0);
        $collaboratorId = (int) ($payload['sub'] ?? 0);

        if (
            ($payload['action'] ?? '') !== self::ACTION
            || $orgId <= 0
            || $collaboratorId <= 0
            || (int) ($payload['exp'] ?? 0) < time()
        ) {
            throw new InvalidRegistrationTokenException();
        }

        // Collaborator rows are tenant-scoped, so the lookup has to run inside
        // the org the token names.
        $this->tenantContext->setOrgId($orgId);

        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            throw new InvalidRegistrationTokenException();
        }

        if (!$collaborator instanceof Collaborator) {
            throw new InvalidRegistrationTokenException();
        }

        $email = trim((string) $collaborator->getEmail());

        if ($email === '' || !hash_equals($this->fingerprint($email), (string) ($payload['emailHash'] ?? ''))) {
            throw new InvalidRegistrationTokenException();
        }

        return ['orgId' => $orgId, 'collaborator' => $collaborator, 'expiresAt' => (int) $payload['exp'], 'issuedAt' => (int) ($payload['iat'] ?? 0)];
    }

    protected function fingerprint(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }
}
