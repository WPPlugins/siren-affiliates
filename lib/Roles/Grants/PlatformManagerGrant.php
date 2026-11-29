<?php

namespace Siren\Roles\Grants;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\ApiKeys\Core\Models\ApiKey;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorApplications;
use Siren\Commerce\Models\Currency;
use Siren\Configs\Core\Models\CustomCurrency;
use Siren\Connect\Core\Models\SaasConnection;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Credits\Core\Models\CreditEntry;
use Siren\CustomEvents\Core\Models\CustomEventType;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Extensions\Stripe\Core\Models\ConnectOnboarding;
use Siren\Fulfillments\Core\Models\Autofulfiller;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Core\Models\PayoutCredentials;
use Siren\Extensions\PayPal\Core\Models\PayPalReceiver;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Metrics\Core\Models\Metric;
use Siren\Notes\Core\Models\DeletedNoteText;
use Siren\Notes\Core\Models\Note;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Organizations\Core\Models\Org;
use Siren\Organizations\Core\Models\OrgWideRecords;
use Siren\Plus\Core\Groups\Models\CollaboratorGroup;
use Siren\Plus\Core\Enrollers\Models\Enroller;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\Programs\Core\Models\Program;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Webhooks\Core\Models\WebhookSubscription;

/**
 * What a Platform Manager may do, on every platform.
 *
 * This is the one definition both platforms read, so the WordPress role and
 * the SaaS role of the same name cannot drift apart. The per-role grant table
 * ({@see RoleGrants}) builds the platform manager's row from it:
 *
 *  - WordPress turns every pair into a capability for platform managers
 *    ({@see \Siren\WordPress\Integration\Listeners\SetUserPermissions}).
 *  - The SaaS answers a platform manager's action checks from it
 *    ({@see \Siren\SaaS\Auth\AuthUser::canDoAction}).
 *
 * Both platforms take out the org-level surfaces kept for admins
 * ({@see RoleGrants::ADMIN_ONLY_TARGETS}).
 *
 * The grant is every action type on every model in {@see self::MODELS}, plus
 * read and update on the generic 'route' target. A new record type that staff
 * should manage goes in the list below and reaches both platforms at once.
 */
final class PlatformManagerGrant
{
    /** The target the generic route gates check. */
    public const ROUTE = 'route';

    /**
     * The actions granted on {@see self::ROUTE}.
     *
     * @var list<string>
     */
    public const ROUTE_ACTIONS = [ActionTypes::Read, ActionTypes::Update];

    /**
     * Every model, or access marker, a platform manager holds all four action
     * types on.
     *
     * @var list<class-string>
     */
    public const MODELS = [
        Collaborator::class,
        // Reviewing collaborator applications and building the forms they
        // come through.
        CollaboratorApplications::class,
        CollaboratorGroup::class,
        Program::class,
        // The rules that add people to programs, distributors and groups, or
        // take them out.
        Enroller::class,
        ProgramGroup::class,
        Conversion::class,
        Obligation::class,
        Fulfillment::class,
        Payout::class,
        Transaction::class,
        Engagement::class,
        Distribution::class,
        Distributor::class,
        Metric::class,
        Note::class,
        // Reading what a deleted handwritten note said. Admins hold every grant.
        DeletedNoteText::class,
        Currency::class,
        CustomCurrency::class,
        CreditEntry::class,
        Autofulfiller::class,
        // Writing Stripe or PayPal keys. Split from Autofulfiller so the
        // payout rules and the provider secrets can be granted apart. A
        // platform manager holds both, as on WordPress.
        PayoutCredentials::class,
        ApiKey::class,
        WebhookSubscription::class,
        CustomEventType::class,
        Org::class,
        Opportunity::class,
        // Coupon codes: the Coupon codes screen, a collaborator's coupons and
        // their codes. Staff manage them on both platforms, and every coupon
        // route checks this target.
        Alias::class,
        // Siren's own products: their names, owners and store listings.
        \Siren\Products\Core\Models\Product::class,
        // Utilities tab, log viewer and repair actions. Admin and platform
        // manager only: logs and status reports can surface system
        // information that should not reach narrower roles.
        UtilitiesAccess::class,
        // Recipe import and export is a config-clone operation. It has its
        // own marker so program CRUD never implies the right to overwrite
        // distributors, collaborators, tracking and commerce settings in bulk.
        RecipeAccess::class,
        // The SaaS connection holds the org API key and decides where engine
        // work goes. A platform-level gate like the two above.
        SaasConnection::class,
        // Inbound connections and the integration catalog. Only the SaaS
        // serves these routes today. WordPress holds the capability unused.
        InboundConnection::class,
        // Org-wide list access. AutoFilterByOwnerMiddleware only skips its
        // forced self-filter for holders of this marker. Staff get it here and
        // the collaborator role never does.
        OrgWideRecords::class,
        // Stripe payout onboarding. Staff can onboard anyone. Collaborators
        // hold the same marker, pinned to their own account by a guard.
        ConnectOnboarding::class,
        // A collaborator's PayPal payout address. Staff set anyone's.
        // Collaborators hold read and update, pinned to themselves by a guard.
        PayPalReceiver::class,
    ];

    /**
     * Whether the grant covers one action on one target.
     *
     * @param string $action One of {@see ActionTypes}.
     * @param string $targetType A model class, an access marker, or 'route'.
     */
    public static function allows(string $action, string $targetType): bool
    {
        if ($targetType === self::ROUTE) {
            return in_array($action, self::ROUTE_ACTIONS, true);
        }

        return ActionTypes::isValid($action) && in_array($targetType, self::MODELS, true);
    }
}
