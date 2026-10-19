<?php

namespace Siren\Properties\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;
use Siren\Properties\Core\Services\ConnectedSiteOwnership;
use Siren\Properties\Service\Exceptions\ExpiredMergeTokenException;
use Siren\Properties\Service\Exceptions\InvalidMergeTokenException;

/**
 * Issues and reads the token in a merge confirmation email.
 *
 * Following the link is the person's consent, so the token proves the
 * reader controls the existing collaborator's mailbox. It is signed rather
 * than stored: it names the org, the store's record, the collaborator it
 * merges into and a fingerprint of that collaborator's address, and it
 * expires after two weeks. A token works once, because the merge ends the
 * store's record, and changing the collaborator's email voids it. A genuine
 * token that ran out says so, so the person can be sent a new one.
 *
 * @see \Siren\SaaS\Collaborators\CollaboratorRecordMerger
 */
class CollaboratorMergeTokens
{
    /** Marks the token's purpose, so no other token signed with the same secret stands in for it. */
    public const ACTION = 'confirm-collaborator-merge';

    private const EXPIRY_SECONDS = 1209600;

    public function __construct(
        protected JwtService $jwt,
        protected CollaboratorDatastore $collaborators,
        protected ConnectedSiteOwnership $ownership,
        protected TenantContextProvider $tenantContext,
    ) {
    }

    /**
     * Issues a token for a store's record in the current org.
     */
    public function issue(Collaborator $into, int $storeCollaboratorId): string
    {
        $now = time();

        return $this->jwt->encodeJwt([
            'action' => self::ACTION,
            'orgId' => $this->tenantContext->getOrgId(),
            'sub' => $storeCollaboratorId,
            'into' => $into->getId(),
            'emailHash' => $this->fingerprint((string) $into->getEmail()),
            'iat' => $now,
            'exp' => $now + self::EXPIRY_SECONDS,
        ]);
    }

    /**
     * Reads a token, points the tenant context at its org, and checks the
     * store's record still waits to merge into the same collaborator, at the
     * same address.
     *
     * @return array{orgId: int, storeCollaboratorId: int, into: Collaborator, propertyId: int}
     * @throws ExpiredMergeTokenException When a genuine link ran out and the record still waits.
     * @throws InvalidMergeTokenException
     * @throws DatastoreErrorException
     */
    public function resolve(string $rawToken): array
    {
        try {
            $payload = $this->jwt->decodeJwt(trim($rawToken));
        } catch (JwtException $e) {
            throw new InvalidMergeTokenException();
        }

        $orgId = (int) ($payload['orgId'] ?? 0);
        $storeCollaboratorId = (int) ($payload['sub'] ?? 0);
        $intoId = (int) ($payload['into'] ?? 0);

        if (
            ($payload['action'] ?? '') !== self::ACTION
            || $orgId <= 0
            || $storeCollaboratorId <= 0
            || $intoId <= 0
        ) {
            throw new InvalidMergeTokenException();
        }

        $this->tenantContext->setOrgId($orgId);

        $pending = $this->ownership->pendingMerge($storeCollaboratorId);

        if ($pending === null || $pending->getMergeInto() !== $intoId) {
            throw new InvalidMergeTokenException();
        }

        // A genuine link that ran out, for a record that still waits.
        if ((int) ($payload['exp'] ?? 0) < time()) {
            throw new ExpiredMergeTokenException(\esc_html($storeCollaboratorId));
        }

        try {
            $into = $this->collaborators->find($intoId);
        } catch (RecordNotFoundException $e) {
            throw new InvalidMergeTokenException();
        }

        $email = $into instanceof Collaborator ? trim((string) $into->getEmail()) : '';

        if ($email === '' || !hash_equals($this->fingerprint($email), (string) ($payload['emailHash'] ?? ''))) {
            throw new InvalidMergeTokenException();
        }

        /** @var Collaborator $into */
        return ['orgId' => $orgId, 'storeCollaboratorId' => $storeCollaboratorId, 'into' => $into, 'propertyId' => $pending->getPropertyId()];
    }

    protected function fingerprint(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }
}
