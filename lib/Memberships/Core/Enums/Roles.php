<?php

namespace Siren\Memberships\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * The roles a membership can hold within an organization.
 *
 * A role is the authorization tier a user carries on one org (it lives on the
 * {@see \Siren\Memberships\Core\Models\Membership}, not the user, so the same
 * person can be an admin of one org and a platform manager of another). Admins
 * run the org itself: its members, billing, API keys and settings. Platform
 * managers run the program: every Siren record type, org-wide, and nothing
 * that belongs to the org's account. Program managers, payout managers and
 * viewers each hold a narrower part of the platform manager's reach. What
 * each role may do is its row in {@see \Siren\Roles\Grants\RoleGrants}.
 *
 * The platform manager role was stored as 'member' until it took the name the
 * WordPress edition already used. {@see self::normalize()} is the one place
 * that still knows the old value.
 *
 * @see \Siren\SaaS\Auth\AuthUser::canDoAction
 * @see \Siren\Roles\Grants\PlatformManagerGrant
 * @see \Siren\Memberships\Service\Services\MembershipService
 */
class Roles
{
    use Enum;

    /** Full control of the organization, including member management. */
    public const Admin = 'admin';

    /**
     * Full operational access to every Siren record type in the org, matching
     * the WordPress role of the same name ({@see \Siren\Roles\Enums\Roles::PlatformManager}).
     * Member management, billing, API keys and changes to the organization
     * record stay with admins.
     *
     * @see \Siren\Roles\Grants\PlatformManagerGrant
     */
    public const PlatformManager = 'platform_manager';

    /**
     * Runs programs day to day: programs, collaborators, applications,
     * conversions, stores and integrations. Reads payouts but doesn't send
     * them, and holds no payout keys.
     *
     * @see \Siren\Roles\Grants\RoleGrants
     */
    public const ProgramManager = 'program_manager';

    /**
     * Runs payouts: approves and sends them, and manages the Stripe and
     * PayPal keys they go out through. Reads the rest of the program without
     * changing it, and doesn't see applications.
     *
     * @see \Siren\Roles\Grants\RoleGrants
     */
    public const PayoutManager = 'payout_manager';

    /**
     * Reads the program and changes nothing, notes included. Payout keys stay
     * hidden from it.
     *
     * @see \Siren\Roles\Grants\RoleGrants
     */
    public const Viewer = 'viewer';

    /**
     * A collaborator's portal-only tie to the org: the person promotes for
     * this org and may see THEIR OWN slice of it (stats, earnings, payout
     * onboarding) — never the org's admin surface.
     *
     * Collaborator memberships are created by the collaborator account
     * claim ({@see \Siren\Collaborators\Service\Services\CollaboratorAccountService}),
     * NOT by member management, and they are not billable seats: the
     * entitlement gate skips them and roster announcements never include
     * them. Member management refuses to create, convert, or remove them.
     */
    public const Collaborator = 'collaborator';

    /**
     * Whether an admin may assign this role through member management (adding,
     * inviting, or changing a member's role).
     *
     * Collaborator is a real role but never admin-assignable: those memberships
     * are created only by the collaborator account claim, and handing one out
     * through member management would bypass the seat/roster semantics the other
     * roles carry. This is the single rule both member management and invites
     * enforce, so they can't drift.
     */
    public static function isAssignableByAdmin(string $role): bool
    {
        return self::isValid($role) && $role !== self::Collaborator;
    }

    /**
     * Whether a role belongs to the org's staff: the people who run the
     * program from the dashboard, as opposed to a collaborator's portal-only
     * tie to the org.
     *
     * This is the one definition of staff. Every gate that asks "staff or
     * collaborator?" reads it ({@see \Siren\SaaS\Auth\RequiresStaffMiddleware},
     * {@see \Siren\SaaS\Auth\ApiKeyAuthMiddleware}), so a new staff role is
     * added here once. It names the roles that are staff and does not say
     * "anything but collaborator", so a role value nobody recognizes is not
     * staff.
     */
    public static function isStaff(string $role): bool
    {
        return in_array($role, [self::Admin, self::PlatformManager, self::ProgramManager, self::PayoutManager, self::Viewer], true);
    }

    /**
     * Maps a role value read from outside the running code onto the current
     * vocabulary: a stored row, an access token claim, or a request body.
     *
     * Platform manager was stored as 'member' before it was renamed. Rows are
     * migrated on boot ({@see \Siren\Memberships\Service\UpgradeRoutines\RenameMemberRoleToPlatformManager}),
     * but an access token issued before the deploy still carries the old claim
     * until it expires, a browser tab opened before the deploy still posts it,
     * and a container from the previous release can write it during a rolling
     * deploy. Every boundary that reads a role passes it through here, so no
     * other code has to know the old name. The old value is written as a
     * literal on purpose: a constant would make it a valid enum value again.
     */
    public static function normalize(string $role): string
    {
        return $role === 'member' ? self::PlatformManager : $role;
    }
}
