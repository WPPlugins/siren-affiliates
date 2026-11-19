<?php

namespace Siren\Memberships\Core\Services;

use Siren\Organizations\Core\Exceptions\OutreachRequiresConfirmedEmailException;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Memberships\Core\Datastores\OrgInvite\Interfaces\OrgInviteDatastore;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Core\Events\MemberInviteRevoked;
use Siren\Memberships\Core\Events\MemberInvited;
use Siren\Memberships\Core\Interfaces\MemberInviteMailer;
use Siren\Memberships\Core\Models\IssuedInvite;
use Siren\Memberships\Core\Models\OrgInvite;
use Siren\Memberships\Service\Exceptions\InvalidInviteException;
use Siren\Memberships\Core\Exceptions\InviteNotFoundException;
use Siren\Memberships\Service\Exceptions\InvalidRoleException;

/**
 * The lifecycle of a pending org invitation: issue a one-time token, resolve a
 * presented token, and burn it on redemption.
 *
 * It deliberately does NOT create the account — that's the accept controller's
 * job, which reuses {@see \Siren\Users\Service\Services\AuthService::register()}
 * exactly as org signup does. This service only owns the invite record and its
 * one-time-token semantics, mirroring the PasswordResets token model: the raw
 * token is emailed once and only its SHA-256 hash is stored.
 */
class OrgInviteService
{
    /** Invitations expire after a week — long enough to act on, short enough to bound risk. */
    private const EXPIRY_SECONDS = 604800;

    public function __construct(
        private readonly OrgInviteDatastore $invites,
        private readonly EventStrategy $events,
        private readonly MemberInviteMailer $mailer,
        private readonly ?OrganizationOutreachGate $outreach = null,
    ) {
    }

    /**
     * Refuses to email an invitation while the org's owner has not confirmed
     * their email address.
     *
     * @throws OutreachRequiresConfirmedEmailException
     */
    private function requireOutreach(): void
    {
        if ($this->outreach !== null && !$this->outreach->canReachPeople()) {
            throw new OutreachRequiresConfirmedEmailException();
        }
    }

    /**
     * Issues an invitation, emails it, and announces it. The result says
     * whether the email went out: the invite is saved either way, and the
     * admin can send it again from the pending list. Rejects the same roles
     * member management rejects — an invite must never be a backdoor to a
     * role add-by-email couldn't assign.
     *
     * @throws InvalidRoleException
     * @throws DatastoreErrorException
     */
    public function invite(int $orgId, string $email, string $role): IssuedInvite
    {
        if (!Roles::isAssignableByAdmin($role)) {
            throw new InvalidRoleException();
        }

        $this->requireOutreach();

        $rawToken = bin2hex(random_bytes(32));

        $created = $this->invites->create([
            'orgId' => $orgId,
            'email' => $email,
            'role' => $role,
            'tokenHash' => hash('sha256', $rawToken),
            'expiresAt' => time() + self::EXPIRY_SECONDS,
            'usedAt' => null,
        ]);

        if (!$created instanceof OrgInvite) {
            throw new DatastoreErrorException('Failed to create the invitation.');
        }

        return new IssuedInvite($created, $this->deliver(new MemberInvited($orgId, $email, $role, $rawToken)));
    }

    /**
     * Emails the invitation, then announces the fact that someone was
     * invited. The email is sent here and not by a listener, because a
     * listener has no way to tell the caller that nothing went out.
     */
    private function deliver(MemberInvited $invited): bool
    {
        $sent = $this->mailer->send($invited);

        $this->events->broadcast($invited);

        return $sent;
    }

    /**
     * Resolves a presented raw token to a still-redeemable invite.
     *
     * @throws InvalidInviteException When the token is unknown, used, or expired.
     * @throws DatastoreErrorException
     */
    public function resolvePending(string $rawToken): OrgInvite
    {
        try {
            $invite = $this->invites->getByTokenHash(hash('sha256', $rawToken));
        } catch (RecordNotFoundException $e) {
            throw new InvalidInviteException();
        }

        if ($invite->isUsed() || $invite->isExpired()) {
            throw new InvalidInviteException();
        }

        return $invite;
    }

    /**
     * Burns the invite so its token can never be redeemed twice.
     *
     * @throws DatastoreErrorException
     */
    public function markUsed(OrgInvite $invite): void
    {
        try {
            $this->invites->update($invite->getId(), ['usedAt' => time()]);
        } catch (RecordNotFoundException $e) {
            // Already gone — redemption is idempotent enough for our purposes.
        }
    }

    /**
     * Lists the invitations to an org that nobody has accepted yet, newest
     * first, one per email address.
     *
     * Inviting the same address twice leaves two rows. The admin thinks of that
     * as one outstanding invite, so only the newest row for an address is
     * listed. An expired invite is still listed, because the admin can resend it.
     *
     * @return OrgInvite[]
     * @throws DatastoreErrorException
     */
    public function listPending(int $orgId): array
    {
        try {
            /** @var OrgInvite[] $invites */
            $invites = $this->invites->andWhere(
                [['column' => 'orgId', 'operator' => '=', 'value' => $orgId]],
                null,
                null,
                'id',
                'DESC'
            );
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $pending = [];

        foreach ($invites as $invite) {
            $key = strtolower($invite->getEmail());

            if ($invite->isUsed() || isset($pending[$key])) {
                continue;
            }

            $pending[$key] = $invite;
        }

        return array_values($pending);
    }

    /**
     * Sends a pending invitation again with a fresh token and a fresh week to
     * accept it. The old token stops working, so only the newest email holds a
     * live link.
     *
     * The result says whether the email went out. The token is rotated either
     * way, so a failed send leaves the invite pending with no live link in
     * anyone's inbox, and sending again is the way forward.
     *
     * @throws InviteNotFoundException When the org has no such pending invite.
     * @throws DatastoreErrorException
     */
    public function resend(int $orgId, int $inviteId): IssuedInvite
    {
        $invite = $this->findPending($orgId, $inviteId);
        $this->requireOutreach();
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = time() + self::EXPIRY_SECONDS;

        try {
            $this->invites->update($invite->getId(), ['tokenHash' => $tokenHash, 'expiresAt' => $expiresAt]);
        } catch (RecordNotFoundException $e) {
            throw new InviteNotFoundException();
        }

        $sent = $this->deliver(new MemberInvited($orgId, $invite->getEmail(), $invite->getRole(), $rawToken, true));

        return new IssuedInvite(new OrgInvite(
            $invite->getId(),
            $invite->getOrgId(),
            $invite->getEmail(),
            $invite->getRole(),
            $tokenHash,
            $expiresAt,
            null,
            $invite->getCreatedDate()
        ), $sent);
    }

    /**
     * Cancels a pending invitation. Every unaccepted invite the org sent to the
     * same address is removed with it, so an older email's link dies too.
     *
     * @throws InviteNotFoundException When the org has no such pending invite.
     * @throws DatastoreErrorException
     */
    public function revoke(int $orgId, int $inviteId): void
    {
        $invite = $this->findPending($orgId, $inviteId);
        $email = strtolower($invite->getEmail());

        try {
            /** @var OrgInvite[] $siblings */
            $siblings = $this->invites->andWhere([['column' => 'orgId', 'operator' => '=', 'value' => $orgId]]);
        } catch (RecordNotFoundException $e) {
            $siblings = [$invite];
        }

        foreach ($siblings as $sibling) {
            if ($sibling->isUsed() || strtolower($sibling->getEmail()) !== $email) {
                continue;
            }

            try {
                $this->invites->delete($sibling->getId());
            } catch (RecordNotFoundException $e) {
                // Already gone, which is what was asked for.
            }
        }

        $this->events->broadcast(new MemberInviteRevoked($orgId, $invite->getRole()));
    }

    /**
     * Finds an invite the org sent that has not been accepted.
     *
     * An invite from another org is reported as not found, the same as an
     * unknown id, so the answer does not reveal that the id exists.
     *
     * @throws InviteNotFoundException
     * @throws DatastoreErrorException
     */
    private function findPending(int $orgId, int $inviteId): OrgInvite
    {
        try {
            $invite = $this->invites->find($inviteId);
        } catch (RecordNotFoundException $e) {
            throw new InviteNotFoundException();
        }

        if (!$invite instanceof OrgInvite || $invite->getOrgId() !== $orgId || $invite->isUsed()) {
            throw new InviteNotFoundException();
        }

        return $invite;
    }
}
