<?php

namespace Siren\Collaborators\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Auth\Builders\JwtPayloadBuilder;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Collaborators\Core\Interfaces\SignupFormTenantBinding;
use Siren\Collaborators\Core\Models\CollaboratorInvitation;

/**
 * Signs an invitation into the token its link carries, and reads it back.
 *
 * The token is the same kind of signed instruction a registration form's
 * settings are ({@see \Siren\Collaborators\Rest\Service\CreateSignupFormJwt}):
 * the programs, distributors and groups the person joins and the status
 * they get. It also names the invited address, so only that person's record
 * is created or completed, and the organization, so a token from one
 * organization can never act in another. It works for 7 days.
 *
 * An invitation that put the person on the collaborator list as invited
 * also names that record ({@see INVITED_ID}). Accepting then completes that
 * record, and a link whose record was cancelled no longer works. A link
 * signed before invited records existed names none and works as it did.
 *
 * Its issuer is its own, so a registration form's token is never read as an
 * invitation. An invitation's claims lack the settings a form token must
 * carry, so it is never read as a form token either.
 */
class CollaboratorInvitationTokens
{
    public const ISSUER = 'siren-collaborator-invitation';

    /** How long an invitation link works, from the try that sends it. */
    public const LIFETIME = '+7 days';

    /** How long an invitation link works, in seconds, for whatever shows when one stops. */
    public const LIFETIME_SECONDS = 7 * 86400;

    /** The claim naming the invited record the invitation completes. */
    public const INVITED_ID = 'invitedId';

    public function __construct(
        protected JwtService $jwt,
        protected SignupFormTenantBinding $tenantBinding
    ) {
    }

    /**
     * Signs the invitation for the organization in context.
     *
     * @param int|null $invitedId The invited record the invitation completes, if it made one.
     */
    public function issue(CollaboratorInvitation $invitation, ?int $invitedId = null): string
    {
        $now = new DateTime();
        $builder = (new JwtPayloadBuilder())
            ->setIssuer(self::ISSUER)
            ->setIssuedAt($now)
            ->setNotBefore($now)
            ->setExpirationTime((new DateTime())->modify(self::LIFETIME))
            ->set('email', $invitation->email)
            ->set('programIds', $invitation->programIds)
            ->set('distributorIds', $invitation->distributorIds)
            ->set('groupIds', $invitation->groupIds)
            ->set('statusOnAccept', $invitation->statusOnAccept);

        if ($invitedId !== null) {
            $builder->set(self::INVITED_ID, $invitedId);
        }

        foreach ($this->tenantBinding->getClaims() as $claim => $value) {
            $builder->set($claim, $value);
        }

        return $this->jwt->encodeJwt($builder->build());
    }

    /**
     * Reads a token's claims, refusing anything that is not a live
     * invitation.
     *
     * @return array<string, mixed>
     * @throws InvalidCollaboratorInvitation When the token is malformed, signed by someone else, expired, or not an invitation.
     */
    public function claims(mixed $token): array
    {
        if (!is_string($token) || trim($token) === '') {
            throw new InvalidCollaboratorInvitation('The invitation link is incomplete.');
        }

        try {
            $claims = $this->jwt->decodeJwt(trim($token));
        } catch (\Throwable $e) {
            throw new InvalidCollaboratorInvitation('This invitation has expired or is not valid.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }

        if (($claims['iss'] ?? null) !== self::ISSUER) {
            throw new InvalidCollaboratorInvitation('This invitation has expired or is not valid.');
        }

        // A token without an expiry is not one this class signed.
        if (!is_numeric($claims['exp'] ?? null) || (int) $claims['exp'] < time()) {
            throw new InvalidCollaboratorInvitation('This invitation has expired or is not valid.');
        }

        return $claims;
    }

    /**
     * The invitation a token carries, once its claims are read.
     *
     * @param array<string, mixed> $claims What {@see claims()} returned.
     * @throws InvalidCollaboratorInvitation When the claims name no address or an unknown status.
     */
    public function invitation(array $claims): CollaboratorInvitation
    {
        try {
            return CollaboratorInvitation::fromArray($claims);
        } catch (\InvalidArgumentException $e) {
            throw new InvalidCollaboratorInvitation('This invitation has expired or is not valid.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
        }
    }

    /**
     * The invited record a token's claims name, or null for a link signed
     * for someone who was already on the list, or before invited records
     * existed.
     *
     * @param array<string, mixed> $claims What {@see claims()} returned.
     */
    public function invitedId(array $claims): ?int
    {
        $id = $claims[self::INVITED_ID] ?? null;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }
}
