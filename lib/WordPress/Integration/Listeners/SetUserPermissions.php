<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Events\UserPermissionsInitialized;
use Siren\Vendor\PHPNomad\Auth\Models\Action;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Adapters\ActionToCapabilityAdapter;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Models\Currency;
use Siren\Connect\Core\Models\LocalDataAccess;
use Siren\Extensions\Stripe\Core\Models\ConnectOnboarding;
use Siren\Extensions\PayPal\Core\Models\PayPalReceiver;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Notes\Core\Models\AnyHandwrittenNote;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Roles\Grants\PlatformManagerGrant;
use WP_User;

class SetUserPermissions implements CanHandle
{
    protected ActionToCapabilityAdapter $actionToCapabilityAdapter;

    public function __construct(ActionToCapabilityAdapter $actionToCapabilityAdapter)
    {
        $this->actionToCapabilityAdapter = $actionToCapabilityAdapter;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $user = wp_get_current_user();
        $actions = ActionTypes::getValues();
        // The platform manager grant is defined once, in platform-agnostic
        // code, and the SaaS reads the same list. Add a record type there, not
        // here, so the two platforms stay in step.
        $models = PlatformManagerGrant::MODELS;
        $caps = [];

        // Set capabilities for things that all siren members should have
        if(
            $user->has_cap('siren_platform_manager') ||
            $user->has_cap('siren_fulfillment_manager') ||
            $user->has_cap('siren_program_manager') ||
            $user->has_cap('siren_creative_manager') ||
            $user->has_cap('siren_goal_manager') ||
            $user->has_cap('siren_collaborator') ||
            $user->has_cap('administrator')
        ){
            $caps[] = $this->actionToCapabilityAdapter->getCapability(new Action(ActionTypes::Read, 'route'));
        }

        if ($user->has_cap('administrator') || $user->has_cap('siren_platform_manager')) {
            foreach (PlatformManagerGrant::ROUTE_ACTIONS as $routeAction) {
                $caps[] = $this->actionToCapabilityAdapter->getCapability(
                    new Action($routeAction, PlatformManagerGrant::ROUTE)
                );
            }

            foreach ($actions as $actionType) {
                foreach ($models as $model) {
                    $caps[] = $this->actionToCapabilityAdapter->getCapability(new Action($actionType, $model));
                }
            }
        }

        // Deleting the local Siren data after cutover can't be undone, so it
        // is administrators only, not platform managers.
        if ($user->has_cap('administrator')) {
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Delete, LocalDataAccess::class)
            );

            // Deleting a handwritten note someone else wrote. The author
            // deletes their own note without it. Siren Cloud keeps it for org
            // admins the same way.
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Delete, AnyHandwrittenNote::class)
            );
        }

        // Collaborator self-access permissions
        // Collaborators can read and update their own profile, and read their own obligations/engagements.
        // The actual filtering to "own data only" is handled by OwnerBoundAccessMiddleware and
        // AutoFilterByOwnerMiddleware in the REST controllers.
        if ($user->has_cap('siren_collaborator')) {
            // Read/update own collaborator profile
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Read, Collaborator::class)
            );
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Update, Collaborator::class)
            );

            // Read own obligations (rewards)
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Read, Obligation::class)
            );

            // Read own engagements
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Read, Engagement::class)
            );

            // Read own payout history (owner-filtered on GetPayouts).
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Read, Payout::class)
            );

            // How to format the amounts on their own rewards and payouts: the
            // currency registry's code, name, symbol and decimal rules. It holds
            // no exchange rates, and the custom currency endpoints stay staff only.
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Read, Currency::class)
            );

            // Stripe payout onboarding for their own account — the connect
            // endpoints' StripeConnectAccessGuard pins mapped users to their
            // own collaborator id.
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Create, ConnectOnboarding::class)
            );
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Read, ConnectOnboarding::class)
            );

            // Their own PayPal payout address, from the portal profile. The
            // receiver endpoints' PayPalReceiverAccessGuard pins them to
            // their own collaborator id.
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Read, PayPalReceiver::class)
            );
            $caps[] = $this->actionToCapabilityAdapter->getCapability(
                new Action(ActionTypes::Update, PayPalReceiver::class)
            );
        }

        // Add the caps in one shot.
        //
        // This listener fires on every request that touches current_user_can()
        // early in plugins_loaded (EDD does this on bootstrap, so it hits every
        // admin page). WP_User::add_cap() writes user_meta on every call —
        // both wp_capabilities and wp_user_level — and invalidates the user-meta
        // cache, so naively looping add_cap() over ~60+ Siren capabilities
        // produced ~130 SELECT umeta_id queries per page load on customer
        // sites, adding ~1.5s of latency per request.
        //
        // Skip entirely if every cap is already present (the steady-state on
        // any user who's loaded a page before). Otherwise, batch the missing
        // ones into a single user_meta write.
        $missing = array_values(array_filter(
            $caps,
            fn(string $cap) => empty($user->caps[$cap])
        ));

        if (empty($missing)) {
            return;
        }

        foreach ($missing as $cap) {
            $user->caps[$cap] = true;
        }
        update_user_meta($user->ID, $user->cap_key, $user->caps);
        $user->get_role_caps();
        $user->update_user_level_from_caps();

        //TODO: SET UP OTHER ROLES AS YOU GO
        /**
         * Administrators access all, including things that would transfer ownership
         * Platform Manager access everything but things that transfer ownership
         * Payout Manager can manage payouts
         * Program Manager manages programs. They can add, remove, approve collaborators for different programs, and also change the programs, goals, and creatives for these programs themselves.
         * Creatives Manager manages creatives. They can add, remove, and otherwise alter creatives for programs.
         * Goals Manager manages goals. They can add, remove, and otherwise alter goals for programs.
         */
    }
}