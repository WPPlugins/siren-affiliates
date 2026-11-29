<?php

namespace Siren\Roles\Grants;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\ApiKeys\Core\Models\ApiKey;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorApplications;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Models\CustomCurrency;
use Siren\Connect\Core\Models\LocalDataAccess;
use Siren\Connect\Core\Models\SaasConnection;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Credits\Core\Models\CreditEntry;
use Siren\Credits\Core\Models\CreditHold;
use Siren\Customers\Core\Models\CustomerDataAccess;
use Siren\CustomEvents\Core\Models\CustomEventType;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Extensions\PayPal\Core\Models\PayPalReceiver;
use Siren\Extensions\Stripe\Core\Models\ConnectOnboarding;
use Siren\Fulfillments\Core\Models\Autofulfiller;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Models\PayoutCredentials;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Memberships\Core\Enums\Roles as MembershipRoles;
use Siren\Metrics\Core\Models\Metric;
use Siren\Notes\Core\Models\AnyHandwrittenNote;
use Siren\Notes\Core\Models\DeletedNoteText;
use Siren\Notes\Core\Models\Note;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Core\Models\OrgWideRecords;
use Siren\Plus\Core\Groups\Models\CollaboratorGroup;
use Siren\Products\Core\Models\Product;
use Siren\Plus\Core\Enrollers\Models\Enroller;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\Programs\Core\Models\Program;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Roles\Enums\Platforms;
use Siren\Roles\Enums\Roles as SirenRoles;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Webhooks\Core\Models\WebhookSubscription;

/**
 * What each role may do, on each platform: the one table both platforms read.
 *
 * A grant is one or more actions on one target. Siren Cloud answers a
 * session's action checks from it ({@see \Siren\SaaS\Auth\AuthUser::canDoAction}),
 * and WordPress writes a capability for each of a role's grants
 * ({@see \Siren\WordPress\Integration\Listeners\SetUserPermissions}). Anything a
 * role's row does not grant is refused.
 *
 * Each row in {@see self::rows()} is keyed by the role's name and holds:
 *
 *  - `wordpress`: the WordPress role or capability that carries the role, or
 *    null when WordPress has no such role.
 *  - `cloud`: whether a Siren Cloud membership can hold the role.
 *  - `grants`: what the role holds. Each grant names its actions, its target
 *    and the platforms it applies on. A role holds the same grants on both
 *    platforms, except where a target only one platform serves
 *    ({@see self::CLOUD_ONLY_TARGETS}, and the WordPress plugin's own
 *    settings, the generic 'route' target, which only WordPress checks).
 *  - `refused`: the targets the role is refused on purpose, per platform, or
 *    {@see self::REFUSES_THE_REST} for a narrow role that holds only what it
 *    lists. Nothing reads it to answer a check. It exists so
 *    {@see \Siren\Tests\Roles\Grants\RoleGrantTableTest} can prove each target
 *    the code checks was decided on purpose for each role.
 *  - `writesNeedActiveCollaborator`: true when the role may only write while
 *    the collaborator it maps to is active. Both platforms keep the reads and
 *    drop the writes for anyone else, the server side of the portal's
 *    "account has been deactivated" screen.
 *
 * The areas the approved role design names map onto targets here:
 * {@see self::PROGRAM_AREA}, {@see self::PAYOUT_AREA}, payout keys
 * ({@see PayoutCredentials}), applications ({@see CollaboratorApplications})
 * and notes ({@see Note}). Reports, analytics and activity read collaborators
 * and notes, which every staff role reads. Members, billing, API keys and
 * org settings stay behind admin-only gates and {@see self::ADMIN_ONLY_TARGETS}.
 *
 * A new role is a new row here and a new value in the enum that names it
 * ({@see MembershipRoles} for Siren Cloud, {@see SirenRoles} for WordPress).
 * Nothing else on the grant path changes.
 *
 * @phpstan-type Grant array{actions: list<string>|'*', target: string, platforms: list<string>}
 * @phpstan-type Row array{
 *     wordpress: string|null,
 *     cloud: bool,
 *     grants: list<Grant>,
 *     refused: array<string, list<string>>|'*',
 *     writesNeedActiveCollaborator: bool
 * }
 */
final class RoleGrants
{
    /** Every action, or every target, in a grant. */
    public const ANY = '*';

    /** A row's `refused` value for a role that holds only what it lists. */
    public const REFUSES_THE_REST = '*';

    /**
     * The org-level surfaces kept for admins on both platforms although the
     * shared Platform Manager grant names them.
     *
     * API keys are credentials that act as the org. The org record is its
     * name, slug and status, which every staff role may read but only an
     * admin changes. On WordPress the admin is the site's administrator.
     *
     * @var list<class-string>
     */
    public const ADMIN_ONLY_TARGETS = [
        ApiKey::class,
        Org::class,
    ];

    /**
     * Targets only Siren Cloud serves a route for. WordPress grants them to
     * nobody, so no WordPress user carries a capability nothing checks.
     *
     * @var list<class-string>
     */
    public const CLOUD_ONLY_TARGETS = [
        // A collaborator's program enrollments, through the record routes a
        // connected site's datastores call.
        CollaboratorsPrograms::class,
        // Links from collaborators to records outside Siren, and the store
        // credit a connected site's checkout reserves.
        Mapping::class,
        CreditHold::class,
        // Exporting and erasing a shopper's data.
        CustomerDataAccess::class,
    ];

    /**
     * Targets refused to a platform manager on both platforms.
     *
     * @var list<class-string>
     */
    protected const PLATFORM_MANAGER_REFUSED = [
        // Deleting a WordPress site's local Siren data. Administrators only on
        // WordPress, and never served on Siren Cloud.
        LocalDataAccess::class,
        // Links from collaborators to records outside Siren, and the store
        // credit a connected site's checkout reserves. On Siren Cloud only an
        // admin, or a connected site's API key, writes them.
        Mapping::class,
        CreditHold::class,
        // Exporting and erasing a shopper's data. An erasure can't be undone,
        // so only an admin, or a connected site for its own customers, does it.
        CustomerDataAccess::class,
        // Deleting a handwritten note someone else wrote. Admins only on both
        // platforms. A platform manager deletes only their own notes.
        AnyHandwrittenNote::class,
    ];

    /**
     * The table's "Programs, groups, distributors, rules", "Collaborators",
     * "Conversions and obligations" and "Stores and integrations" areas. A
     * program manager changes them, and a payout manager and a viewer read
     * them.
     *
     * @var list<string>
     */
    public const PROGRAM_AREA = [
        // Programs, groups, distributors and rules.
        Program::class,
        Enroller::class,
        ProgramGroup::class,
        CollaboratorGroup::class,
        Distributor::class,
        Distribution::class,
        Metric::class,
        CustomEventType::class,
        Currency::class,
        CustomCurrency::class,
        // Collaborators, their program enrollments and their coupon codes.
        Collaborator::class,
        CollaboratorsPrograms::class,
        Alias::class,
        // Conversions and obligations, and the sales, engagements and
        // customers they come from.
        Conversion::class,
        Obligation::class,
        Transaction::class,
        Engagement::class,
        Opportunity::class,
        // Stores and integrations: products, inbound store connections and
        // outbound webhooks.
        Product::class,
        InboundConnection::class,
        WebhookSubscription::class,
    ];

    /**
     * The table's "Payouts and fulfillments" area: fulfillments, payouts,
     * the payout rules, store credit balances and each collaborator's payout
     * destination. A payout manager changes them, and a program manager and
     * a viewer read them. Approving a payout and sending it are one
     * permission, update on {@see Payout}, so whoever approves also sends.
     *
     * @var list<string>
     */
    public const PAYOUT_AREA = [
        Fulfillment::class,
        Payout::class,
        Autofulfiller::class,
        CreditEntry::class,
        ConnectOnboarding::class,
        PayPalReceiver::class,
    ];

    /**
     * Targets every narrower staff role is refused: org-level surfaces and
     * the admin and platform manager tools that reach across every area.
     *
     * @var list<string>
     */
    protected const NARROW_ROLE_REFUSED = [
        // API keys act as the org. Admins only.
        ApiKey::class,
        // Logs, status reports and repairs can surface system information.
        UtilitiesAccess::class,
        // A recipe writes programs, distributors, collaborators, payout
        // rules and record links at once, more than any narrower role holds.
        RecipeAccess::class,
        // The Siren Cloud connection holds the org's API key and decides
        // where engine work goes.
        SaasConnection::class,
        LocalDataAccess::class,
        Mapping::class,
        CreditHold::class,
        CustomerDataAccess::class,
        // Deleting a colleague's note, and reading what a deleted note said,
        // stay with admins and platform managers.
        AnyHandwrittenNote::class,
        DeletedNoteText::class,
    ];

    /** @var array<string, Row>|null */
    private static ?array $rows = null;

    /** @var array<string, array<string, array<string, array<string, true>|true>>>|null */
    private static ?array $index = null;

    /**
     * The table: every role and what it holds.
     *
     * @return array<string, Row>
     */
    public static function rows(): array
    {
        if (self::$rows !== null) {
            return self::$rows;
        }

        $both = [Platforms::Cloud, Platforms::WordPress];
        $all = array_values(ActionTypes::getValues());
        $read = [ActionTypes::Read];

        // The collaborator role's whole grant: the self-access set both
        // portals give a collaborator. OwnerBoundAccessMiddleware and
        // AutoFilterByOwnerMiddleware scope every one of these surfaces to
        // the caller's own rows.
        $collaboratorGrants = [
            self::grant([ActionTypes::Read, ActionTypes::Update], Collaborator::class, $both),
            self::grant([ActionTypes::Read], Obligation::class, $both),
            self::grant([ActionTypes::Read], Engagement::class, $both),
            // Their own payout history, the portal's "did I get paid?"
            // surface, owner-scoped by AutoFilterByOwnerMiddleware on GetPayouts.
            self::grant([ActionTypes::Read], Payout::class, $both),
            // How to format the amounts on their own rewards and payouts: the
            // currency registry's code, name, symbol and decimal rules. It
            // holds no exchange rates, and the custom currency endpoints stay
            // staff only.
            self::grant([ActionTypes::Read], Currency::class, $both),
            // Payout onboarding for their own account. The connect endpoints'
            // StripeConnectAccessGuard pins mapped callers to their own id.
            self::grant([ActionTypes::Create, ActionTypes::Read], ConnectOnboarding::class, $both),
            // Their own PayPal payout address, from the portal profile. The
            // receiver endpoints' PayPalReceiverAccessGuard pins them to their
            // own collaborator id.
            self::grant([ActionTypes::Read, ActionTypes::Update], PayPalReceiver::class, $both),
            // Every WordPress Siren role reads the generic route target, the
            // plugin's own settings. Only WordPress checks it.
            self::grant([ActionTypes::Read], PlatformManagerGrant::ROUTE, [Platforms::WordPress]),
        ];

        // What every narrower staff role reads whatever its area: the org's
        // name and status, which the dashboard shows every staff session,
        // org-wide lists instead of a collaborator's own slice, and the
        // WordPress plugin's settings.
        $staffReads = [
            self::grant($read, Org::class, $both),
            self::grant($read, OrgWideRecords::class, $both),
            self::grant($read, PlatformManagerGrant::ROUTE, $both),
        ];

        return self::$rows = [
            // Full control. On Siren Cloud an admin passes every check. On
            // WordPress an administrator holds every action on every target
            // WordPress serves, the same answer.
            MembershipRoles::Admin => [
                'wordpress' => 'administrator',
                'cloud' => true,
                'grants' => [
                    self::grant(self::ANY, self::ANY, [Platforms::Cloud]),
                    ...self::grantEach(
                        array_values(array_diff(GrantTargets::all(), self::CLOUD_ONLY_TARGETS)),
                        $all,
                        [Platforms::WordPress]
                    ),
                ],
                'refused' => [
                    Platforms::Cloud => [],
                    Platforms::WordPress => self::CLOUD_ONLY_TARGETS,
                ],
                'writesNeedActiveCollaborator' => false,
            ],

            // Runs the program: the shared Platform Manager grant
            // ({@see PlatformManagerGrant}), less the org surfaces kept for
            // admins, so the two platforms' roles of that name hold the same
            // list.
            MembershipRoles::PlatformManager => [
                'wordpress' => 'siren_' . SirenRoles::PlatformManager,
                'cloud' => true,
                'grants' => [
                    ...self::grantEach(
                        array_values(array_diff(PlatformManagerGrant::MODELS, self::ADMIN_ONLY_TARGETS)),
                        $all,
                        $both
                    ),
                    // The dashboard reads the org's name and status for every
                    // staff session.
                    self::grant($read, Org::class, $both),
                    // A collaborator's program enrollments are part of running
                    // collaborators. Only Siren Cloud serves the record routes
                    // a connected site's datastores call, which check it.
                    self::grant($all, CollaboratorsPrograms::class, [Platforms::Cloud]),
                    self::grant(PlatformManagerGrant::ROUTE_ACTIONS, PlatformManagerGrant::ROUTE, $both),
                ],
                'refused' => [
                    Platforms::Cloud => [ApiKey::class, ...self::PLATFORM_MANAGER_REFUSED],
                    Platforms::WordPress => [ApiKey::class, CollaboratorsPrograms::class, ...self::PLATFORM_MANAGER_REFUSED],
                ],
                'writesNeedActiveCollaborator' => false,
            ],

            // Runs programs day to day: changes programs, collaborators,
            // applications, conversions, stores and integrations, and writes
            // notes. Reads payouts without sending them, and never sees the
            // Stripe or PayPal keys.
            MembershipRoles::ProgramManager => [
                'wordpress' => 'siren_' . SirenRoles::ProgramManager,
                'cloud' => true,
                'grants' => [
                    ...self::grantWhereServed(self::PROGRAM_AREA, $all),
                    ...self::grantWhereServed([CollaboratorApplications::class], $all),
                    ...self::grantWhereServed(self::PAYOUT_AREA, $read),
                    self::grant($all, Note::class, $both),
                    ...$staffReads,
                ],
                'refused' => self::narrowRefused([PayoutCredentials::class]),
                'writesNeedActiveCollaborator' => false,
            ],

            // Runs payouts: approves and sends payouts and fulfillments,
            // manages the Stripe and PayPal keys, and writes notes. Reads the
            // rest of the program without changing it, and doesn't see
            // applications.
            MembershipRoles::PayoutManager => [
                'wordpress' => 'siren_' . SirenRoles::PayoutManager,
                'cloud' => true,
                'grants' => [
                    ...self::grantWhereServed(self::PROGRAM_AREA, $read),
                    ...self::grantWhereServed(self::PAYOUT_AREA, $all),
                    self::grant($all, PayoutCredentials::class, $both),
                    self::grant($all, Note::class, $both),
                    ...$staffReads,
                ],
                'refused' => self::narrowRefused([CollaboratorApplications::class]),
                'writesNeedActiveCollaborator' => false,
            ],

            // Reads the program and changes nothing, notes included. It reads
            // applications and payouts, never the payout keys.
            MembershipRoles::Viewer => [
                'wordpress' => 'siren_' . SirenRoles::Viewer,
                'cloud' => true,
                'grants' => [
                    ...self::grantWhereServed(self::PROGRAM_AREA, $read),
                    ...self::grantWhereServed([CollaboratorApplications::class], $read),
                    ...self::grantWhereServed(self::PAYOUT_AREA, $read),
                    self::grant($read, Note::class, $both),
                    ...$staffReads,
                ],
                'refused' => self::narrowRefused([PayoutCredentials::class]),
                'writesNeedActiveCollaborator' => false,
            ],

            // A collaborator's portal-only tie to the org: their own slice of
            // it, never the org's admin surface. On both platforms they only
            // read while their collaborator is not active.
            MembershipRoles::Collaborator => [
                'wordpress' => 'siren_' . SirenRoles::Collaborator,
                'cloud' => true,
                'grants' => $collaboratorGrants,
                'refused' => self::REFUSES_THE_REST,
                'writesNeedActiveCollaborator' => true,
            ],
        ];
    }

    /**
     * Whether a role may take one action on one target on a platform.
     *
     * An unknown role, or one the platform does not carry, may do nothing.
     *
     * @param string $role A role name, as a row of {@see self::rows()} is keyed.
     * @param string $platform One of {@see Platforms}.
     * @param string $action One of {@see ActionTypes}.
     * @param string $target A model class, an access marker, or 'route'.
     */
    public static function allows(string $role, string $platform, string $action, string $target): bool
    {
        $grants = self::index()[$platform][$role] ?? [];

        foreach ([$target, self::ANY] as $held) {
            $actions = $grants[$held] ?? [];

            if ($actions === true || isset($actions[$action])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a role may only write while the collaborator it maps to is active.
     */
    public static function writesNeedActiveCollaborator(string $role): bool
    {
        return self::rows()[$role]['writesNeedActiveCollaborator'] ?? false;
    }

    /**
     * Every action and target a role holds on a platform, as pairs.
     *
     * A grant of every target lists each target {@see GrantTargets} knows.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function pairs(string $role, string $platform): array
    {
        $row = self::rows()[$role] ?? null;

        if ($row === null || !self::servesOn($row, $platform)) {
            return [];
        }

        $pairs = [];

        foreach ($row['grants'] as $grant) {
            if (!in_array($platform, $grant['platforms'], true)) {
                continue;
            }

            $actions = $grant['actions'] === self::ANY ? ActionTypes::getValues() : $grant['actions'];
            $targets = $grant['target'] === self::ANY ? GrantTargets::all() : [$grant['target']];

            foreach ($targets as $target) {
                foreach ($actions as $action) {
                    $pairs[$action . ' ' . $target] = [$action, $target];
                }
            }
        }

        return array_values($pairs);
    }

    /**
     * What a session holds, in the form the dashboard reads: each action
     * with its target's stable key ({@see GrantTargets}).
     *
     * A role whose writes need an active collaborator keeps only its reads
     * when `$collaboratorActive` is false, as its action checks would answer.
     *
     * @return list<array{action: string, target: string}>
     */
    public static function sessionGrants(string $role, string $platform, bool $collaboratorActive): array
    {
        $readOnly = self::writesNeedActiveCollaborator($role) && !$collaboratorActive;
        $grants = [];

        foreach (self::pairs($role, $platform) as [$action, $target]) {
            $key = GrantTargets::keyFor($target);

            if ($key === null || ($readOnly && $action !== ActionTypes::Read)) {
                continue;
            }

            $grants[] = ['action' => $action, 'target' => $key];
        }

        return $grants;
    }

    /**
     * The WordPress role or capability that carries each role WordPress has.
     *
     * @return array<string, string> Role name to WordPress role.
     */
    public static function wordPressRoles(): array
    {
        $roles = [];

        foreach (self::rows() as $role => $row) {
            if ($row['wordpress'] !== null) {
                $roles[$role] = $row['wordpress'];
            }
        }

        return $roles;
    }

    /** @param Row $row */
    private static function servesOn(array $row, string $platform): bool
    {
        return $platform === Platforms::Cloud ? $row['cloud'] : $row['wordpress'] !== null;
    }

    /**
     * The table as a lookup: platform, then role, then target, then action.
     * A target, or the role's whole entry, of true holds every action.
     *
     * @return array<string, array<string, array<string, array<string, true>|true>>>
     */
    private static function index(): array
    {
        if (self::$index !== null) {
            return self::$index;
        }

        $index = [];

        foreach (self::rows() as $role => $row) {
            foreach (Platforms::getValues() as $platform) {
                $index[$platform][$role] = [];

                if (!self::servesOn($row, $platform)) {
                    continue;
                }

                foreach ($row['grants'] as $grant) {
                    if (!in_array($platform, $grant['platforms'], true)) {
                        continue;
                    }

                    $target = $grant['target'];
                    $held = $index[$platform][$role][$target] ?? [];

                    if ($held === true || $grant['actions'] === self::ANY) {
                        $index[$platform][$role][$target] = true;
                        continue;
                    }

                    foreach ($grant['actions'] as $action) {
                        $held[$action] = true;
                    }

                    $index[$platform][$role][$target] = $held;
                }
            }
        }

        return self::$index = $index;
    }

    /**
     * A narrower role's refused targets on each platform: the ones every
     * narrower role refuses, plus its own. WordPress refuses the Cloud-only
     * targets too, since it serves none of them.
     *
     * @param list<string> $refused
     * @return array<string, list<string>>
     */
    private static function narrowRefused(array $refused): array
    {
        return [
            Platforms::Cloud => array_values(array_unique([...self::NARROW_ROLE_REFUSED, ...$refused])),
            Platforms::WordPress => array_values(array_unique([
                ...self::NARROW_ROLE_REFUSED,
                ...$refused,
                ...self::CLOUD_ONLY_TARGETS,
            ])),
        ];
    }

    /**
     * One grant.
     *
     * @param list<string>|'*' $actions
     * @param list<string> $platforms
     * @return Grant
     */
    private static function grant(array|string $actions, string $target, array $platforms): array
    {
        return ['actions' => $actions, 'target' => $target, 'platforms' => $platforms];
    }

    /**
     * The same actions on each of several targets, on both platforms, except
     * a Cloud-only target, which only Siren Cloud grants.
     *
     * @param list<string> $targets
     * @param list<string> $actions
     * @return list<Grant>
     */
    private static function grantWhereServed(array $targets, array $actions): array
    {
        return array_map(
            fn(string $target) => self::grant(
                $actions,
                $target,
                in_array($target, self::CLOUD_ONLY_TARGETS, true) ? [Platforms::Cloud] : [Platforms::Cloud, Platforms::WordPress]
            ),
            $targets
        );
    }

    /**
     * The same actions on each of several targets.
     *
     * @param list<string> $targets
     * @param list<string> $actions
     * @param list<string> $platforms
     * @return list<Grant>
     */
    private static function grantEach(array $targets, array $actions, array $platforms): array
    {
        return array_map(fn(string $target) => self::grant($actions, $target, $platforms), $targets);
    }
}
