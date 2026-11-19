<?php

namespace Siren\Memberships\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore;
use Siren\Memberships\Core\Enums\Roles;
use Siren\Memberships\Core\Events\MemberAdded;
use Siren\Memberships\Core\Events\MemberRemoved;
use Siren\Memberships\Core\Events\MemberRoleChanged;
use Siren\Memberships\Core\Models\Membership;
use Siren\Memberships\Service\Exceptions\InvalidRoleException;
use Siren\Memberships\Service\Exceptions\LastAdminException;
use Siren\Memberships\Service\Exceptions\MemberAlreadyExistsException;
use Siren\Memberships\Service\Exceptions\MemberNotFoundException;
use Siren\Organizations\Core\Exceptions\OutreachRequiresConfirmedEmailException;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Models\User;

/**
 * Manages the members of an organization: who belongs, with what role.
 *
 * This is the domain heart of member management — the REST controllers are thin
 * adapters over it. Every method names the organization explicitly rather than
 * reading ambient tenant context, so the service is callable from anywhere and
 * its behavior is obvious from its arguments.
 *
 * Two invariants are enforced here rather than at the edges:
 *  - Roles are drawn from the known vocabulary ({@see Roles}).
 *  - An organization always keeps at least one active admin, so it can never
 *    lock itself out of member management by removing or demoting the last one.
 *
 * Adding a member currently attaches an EXISTING account to the org. Inviting a
 * brand-new user (who has no account yet) is a separate flow that depends on
 * identity provisioning and converges with self-serve signup; it is not handled
 * here.
 *
 * @see \Siren\Memberships\Core\Enums\Roles
 */
class MembershipService
{
    protected MembershipDatastore $memberships;
    protected UserDatastore $users;
    protected EventStrategy $events;
    protected ?MembershipPropertyService $grants;
    protected ?OrganizationOutreachGate $outreach;

    public function __construct(
        MembershipDatastore $memberships,
        UserDatastore $users,
        EventStrategy $events,
        ?MembershipPropertyService $grants = null,
        ?OrganizationOutreachGate $outreach = null
    ) {
        $this->outreach = $outreach;
        $this->memberships = $memberships;
        $this->users = $users;
        $this->events = $events;
        $this->grants = $grants;
    }

    /**
     * Lists the organization's members, each enriched with the account email.
     *
     * Memberships whose user account no longer exists are skipped rather than
     * surfaced as broken rows.
     *
     * @param int $orgId
     * @return array<int, array{userId: int, email: string, role: string, status: string}>
     * @throws DatastoreErrorException
     */
    public function listMembers(int $orgId): array
    {
        $result = [];

        foreach ($this->memberships->getByOrg($orgId) as $membership) {
            // Collaborator memberships are a portal-access tie, not org
            // membership — they never appear in member management.
            if ($membership->getRole() === Roles::Collaborator) {
                continue;
            }

            try {
                $user = $this->users->find($membership->getUserId());
            } catch (RecordNotFoundException $e) {
                continue;
            }

            $result[] = [
                'userId' => $membership->getUserId(),
                'email' => $user instanceof User ? $user->getEmail() : '',
                'role' => $membership->getRole(),
                'status' => $membership->getStatus(),
            ];
        }

        return $result;
    }

    /**
     * One page of an organization's members, in the order they joined, with
     * how many members there are in all.
     *
     * The collaborator role is left out by the query, not after it. An org
     * can hold thousands of collaborator memberships and a handful of staff,
     * and the full list used to load every one of them to find the staff.
     *
     * The lookup runs in the current tenant, so the org must be the one the
     * session is in. A membership whose account no longer exists is skipped,
     * so a page can hold fewer rows than were asked for.
     *
     * @param int<1, max> $number
     * @param int<1, max>|null $offset
     * @return array{members: array<int, array{userId: int, email: string, role: string, status: string, propertyIds?: int[]|null}>, total: int}
     * @throws DatastoreErrorException
     */
    public function listMembersPage(int $orgId, int $number, ?int $offset): array
    {
        $staff = [
            ['column' => 'orgId', 'operator' => '=', 'value' => $orgId],
            ['column' => 'role', 'operator' => '!=', 'value' => Roles::Collaborator],
        ];

        try {
            /** @var Membership[] $memberships */
            $memberships = $this->memberships->andWhere($staff, $number, $offset, 'id', 'ASC');
        } catch (RecordNotFoundException $e) {
            $memberships = [];
        }

        $members = [];

        foreach ($memberships as $membership) {
            try {
                $user = $this->users->find($membership->getUserId());
            } catch (RecordNotFoundException $e) {
                continue;
            }

            $member = [
                'userId' => $membership->getUserId(),
                'email' => $user instanceof User ? $user->getEmail() : '',
                'role' => $membership->getRole(),
                'status' => $membership->getStatus(),
            ];

            // The Properties the member may reach, null for every one. A
            // Property's page lists who can reach it from this, in place of
            // a request per member.
            if ($this->grants !== null) {
                $member['propertyIds'] = $this->grants->accessibleFor($membership->getId());
            }

            $members[] = $member;
        }

        return ['members' => $members, 'total' => $this->memberships->countAndWhere($staff)];
    }

    /**
     * Adds an existing user (looked up by email) to the organization.
     *
     * @param int $orgId
     * @param string $email The email of an existing account.
     * @param string $role A role from {@see Roles}.
     * @return Membership The created membership.
     * @throws InvalidRoleException When the role is not recognized.
     * @throws MemberNotFoundException When no account exists for the email.
     * @throws MemberAlreadyExistsException When the user already belongs to the org.
     * @throws OutreachRequiresConfirmedEmailException While the org's owner has not confirmed their email.
     * @throws DatastoreErrorException
     */
    public function addMember(int $orgId, string $email, string $role): Membership
    {
        $this->assertValidRole($role);

        // A second admin planted before the owner proves the address would
        // keep the org after the owner recovers it.
        if ($this->outreach !== null && !$this->outreach->canReachPeople()) {
            throw new OutreachRequiresConfirmedEmailException();
        }

        try {
            $user = $this->users->getByEmail($email);
        } catch (RecordNotFoundException $e) {
            throw new MemberNotFoundException('No account exists for that email address.');
        }

        try {
            $this->memberships->getByUserAndOrg($user->getId(), $orgId);
            throw new MemberAlreadyExistsException();
        } catch (RecordNotFoundException $e) {
            // Not yet a member — the expected path.
        }

        $created = $this->memberships->create([
            'userId' => $user->getId(),
            'orgId' => $orgId,
            'role' => $role,
            'status' => 'active',
        ]);

        if (!$created instanceof Membership) {
            throw new DatastoreErrorException('Failed to create the membership.');
        }

        // Announce the fact AFTER the row exists so listeners (entitlement
        // sync, future audit trails) observe committed state.
        $this->announceMemberAdded($orgId, $user->getId(), $user->getEmail(), $role);

        return $created;
    }

    /**
     * Announces that a person now holds a seat in the org.
     *
     * Every path that gives someone a seat calls this once the membership row
     * exists: an admin adding an existing account ({@see addMember()}), an
     * invite being accepted, and an operator adding a member from the console.
     * On the SaaS the entitlement service hears it and lets that person past
     * its login gate. A seat nobody announced is a teammate who is locked out.
     *
     * A collaborator membership is not a seat and is never announced. The
     * rule lives here so no caller has to remember it.
     *
     * Paths that deliberately do not call this: collaborator registration and
     * the collaborator account claim (not seats), org signup (the first admin
     * is the owner, announced with the org itself), and provisioning (the
     * entitlement service asked for that account, so it already knows).
     *
     * @param int $orgId The org the person joined.
     * @param int $userId The person's user id.
     * @param string $email The person's email, which downstream systems key on.
     * @param string $role The membership role.
     * @param bool $acceptedInvite Whether the person joined by accepting an invitation.
     */
    public function announceMemberAdded(int $orgId, int $userId, string $email, string $role, bool $acceptedInvite = false): void
    {
        if (!Roles::isAssignableByAdmin($role)) {
            return;
        }

        $this->events->broadcast(new MemberAdded($orgId, $userId, $email, $role, $acceptedInvite));
    }

    /**
     * Changes a member's role within the organization.
     *
     * @param int $orgId
     * @param int $userId
     * @param string $role A role from {@see Roles}.
     * @return Membership The updated membership.
     * @throws InvalidRoleException When the role is not recognized.
     * @throws MemberNotFoundException When the user is not a member of the org.
     * @throws LastAdminException When this would demote the org's last admin.
     * @throws DatastoreErrorException
     */
    public function changeRole(int $orgId, int $userId, string $role): Membership
    {
        $this->assertValidRole($role);

        $membership = $this->requireMembership($orgId, $userId);

        if ($membership->getRole() === Roles::Collaborator) {
            // Converting a collaborator tie into a seat must go through
            // addMember-style intent (and its roster announcement), not a
            // silent role edit on a row member management can't even see.
            throw new MemberNotFoundException('That user is not a member of this organization.');
        }

        $isDemotingAdmin = $membership->getRole() === Roles::Admin && $role !== Roles::Admin;
        if ($isDemotingAdmin && $this->countActiveAdmins($orgId) <= 1) {
            throw new LastAdminException('You cannot remove the last admin. Promote another member first.');
        }

        $this->memberships->update($membership->getId(), ['role' => $role]);

        if ($membership->getRole() !== $role) {
            $this->events->broadcast(new MemberRoleChanged($orgId, $userId, $membership->getRole(), $role));
        }

        return $this->requireMembership($orgId, $userId);
    }

    /**
     * Removes a member from the organization.
     *
     * @param int $orgId
     * @param int $userId
     * @return void
     * @throws MemberNotFoundException When the user is not a member of the org.
     * @throws LastAdminException When this would remove the org's last admin.
     * @throws DatastoreErrorException
     */
    public function removeMember(int $orgId, int $userId): void
    {
        $membership = $this->requireMembership($orgId, $userId);

        if ($membership->getRole() === Roles::Collaborator) {
            // Not member management's row to touch: removing it would also
            // fire a roster-removal announcement for a person who was never
            // announced as a seat. The collaborator lifecycle owns it.
            throw new MemberNotFoundException('That user is not a member of this organization.');
        }

        if ($membership->getRole() === Roles::Admin && $this->countActiveAdmins($orgId) <= 1) {
            throw new LastAdminException('You cannot remove the last admin. Promote another member first.');
        }

        // Resolve the email before the delete: the event carries it because
        // the userId → email join is gone once the row is.
        $user = $this->users->find($userId);
        $email = $user instanceof User ? $user->getEmail() : '';

        // The member's property grants are keyed by the membership. Remove
        // them first, or they stay behind naming a membership that is gone.
        $this->grants?->setFor($membership->getId(), []);

        $this->memberships->delete($membership->getId());

        $this->events->broadcast(new MemberRemoved($orgId, $userId, $email));
    }

    /**
     * Resolves the membership for a user within an org, or fails.
     *
     * @throws MemberNotFoundException
     * @throws DatastoreErrorException
     */
    protected function requireMembership(int $orgId, int $userId): Membership
    {
        try {
            return $this->memberships->getByUserAndOrg($userId, $orgId);
        } catch (RecordNotFoundException $e) {
            throw new MemberNotFoundException('That user is not a member of this organization.');
        }
    }

    /**
     * Counts the organization's active admins.
     *
     * @throws DatastoreErrorException
     */
    protected function countActiveAdmins(int $orgId): int
    {
        $admins = Arr::filter(
            $this->memberships->getByOrg($orgId),
            fn(Membership $m) => $m->getRole() === Roles::Admin && $m->getStatus() === 'active'
        );

        return count($admins);
    }

    /**
     * @throws InvalidRoleException
     */
    protected function assertValidRole(string $role): void
    {
        if (!Roles::isAssignableByAdmin($role)) {
            throw new InvalidRoleException();
        }
    }
}
