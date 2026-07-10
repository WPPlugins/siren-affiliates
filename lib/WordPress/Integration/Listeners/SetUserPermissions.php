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
use Siren\Conversions\Core\Models\Conversion;
use Siren\Utilities\Core\Models\UtilitiesAccess;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Metrics\Core\Models\Metric;
use Siren\Notes\Core\Models\Note;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Plus\Core\Groups\Models\CollaboratorGroup;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\Programs\Core\Models\Program;
use Siren\Recipes\Core\Models\RecipeAccess;
use Siren\Transactions\Core\Models\Transaction;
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
        $models = [
            Collaborator::class,
            CollaboratorGroup::class,
            Program::class,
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
            Currency::class,
            Opportunity::class,
            // Utilities tab + log viewer + repair actions. Admin/platform
            // manager only — logs and status reports can surface
            // cross-tenant/system info that shouldn't leak to program
            // or fulfillment managers.
            UtilitiesAccess::class,
            // Recipe import/export is a config-clone operation. Gated on
            // its own marker so Program Manager's program CRUD doesn't
            // accidentally imply the right to bulk-overwrite distributors,
            // collaborators, tracking, and commerce settings via a recipe.
            RecipeAccess::class,
        ];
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
            $caps[] = $this->actionToCapabilityAdapter->getCapability(new Action(ActionTypes::Update, 'route'));

            foreach ($actions as $actionType) {
                foreach ($models as $model) {
                    $caps[] = $this->actionToCapabilityAdapter->getCapability(new Action($actionType, $model));
                }
            }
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