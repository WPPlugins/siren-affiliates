<?php

namespace Siren\Users\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Users\Service\Exceptions\CollaboratorLinkForAnotherAccountException;
use Siren\Users\Service\Exceptions\InvalidCollaboratorLinkException;

/**
 * Issues and redeems the single-use token in a "Link another email" message.
 *
 * The token names the account that asked and the address it was sent to, and
 * expires after an hour. Whoever opens it proves they read mail at that
 * address. Redeeming it needs the same account signed in, so a forwarded or
 * intercepted link can't attach someone's collaborators to a stranger's
 * account.
 *
 * It is signed rather than stored, and spent on use through
 * {@see SingleUseTokens}, so two requests racing with one token can't both
 * succeed.
 *
 * @see CollaboratorAccountLinks::confirmAddressLink
 */
class CollaboratorAddressLinkTokens
{
    /** Marks the token's purpose, so no other token signed with the same secret can stand in for it. */
    public const ACTION = 'link-collaborator-address';

    /** One hour. Long enough to switch to a mail app and back. */
    public const EXPIRY_SECONDS = 3600;

    /** Keeps spent link tokens apart from other spent tokens. */
    public const SPENT_KIND = 'collaborator-link';

    public function __construct(
        protected JwtService $jwt,
        protected SingleUseTokens $spent,
    ) {
    }

    public function issue(int $userId, string $address): string
    {
        $now = time();

        return $this->jwt->encodeJwt([
            'action' => self::ACTION,
            'sub' => $userId,
            'email' => trim($address),
            'jti' => bin2hex(random_bytes(16)),
            'iat' => $now,
            'exp' => $now + self::EXPIRY_SECONDS,
        ]);
    }

    /**
     * Checks a token for the signed-in account and spends it.
     *
     * @return string The address the token was sent to.
     * @throws InvalidCollaboratorLinkException When it is malformed, expired, or spent.
     * @throws CollaboratorLinkForAnotherAccountException When another account asked for it. The token is not spent.
     * @throws DatastoreErrorException When the spend can't be recorded. The token is not linked.
     */
    public function redeem(string $rawToken, int $userId): string
    {
        try {
            $payload = $this->jwt->decodeJwt($rawToken);
        } catch (JwtException $e) {
            throw new InvalidCollaboratorLinkException();
        }

        $address = trim((string) ($payload['email'] ?? ''));
        $jti = (string) ($payload['jti'] ?? '');
        $expiresAt = (int) ($payload['exp'] ?? 0);

        if (
            ($payload['action'] ?? '') !== self::ACTION
            || $address === ''
            || $jti === ''
            || (int) ($payload['sub'] ?? 0) <= 0
            || $expiresAt < time()
        ) {
            throw new InvalidCollaboratorLinkException();
        }

        if ((int) $payload['sub'] !== $userId) {
            throw new CollaboratorLinkForAnotherAccountException();
        }

        if (!$this->spent->spend(self::SPENT_KIND, $jti, $expiresAt)) {
            throw new InvalidCollaboratorLinkException('This link was already used. Ask for a new one from your portal if you need it.');
        }

        return $address;
    }
}
