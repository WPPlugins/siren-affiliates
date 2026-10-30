<?php

namespace Siren\Engagements\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Engagements\Core\Interfaces\CouponAliasScope;
use Siren\Engagements\Core\Services\UnscopedCouponAliases;
use Siren\Engagements\Core\Events\EngagementCalculationRegistryInitiated;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Events\ProgramEligibilityResolverRegistryInitiated;
use Siren\Engagements\Core\Facades\Engagements;
use Siren\Engagements\Core\Listeners\RegisterCoreEngagementCalculations;
use Siren\Engagements\Core\Listeners\RegisterCoreEngagementResolvers;
use Siren\Engagements\Core\Listeners\RegisterCoreProgramEligibilityResolvers;
use Siren\Engagements\Core\Listeners\RegisterEngagementFieldStrategies;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;

class Initializer implements HasFacades, HasListeners, HasClassDefinitions
{
    /**
     * @return array<class-string, class-string|class-string[]>
     */
    public function getClassDefinitions(): array
    {
        return [
            // Every coupon alias credits a coupon use. Siren Cloud replaces
            // this, so a connected store's coupon credits only its own sales.
            UnscopedCouponAliases::class => CouponAliasScope::class,
            // A coupon use finds its collaborator through the aliases, until
            // a build that keeps coupon records replaces this.
            \Siren\Engagements\Core\Locators\CollaboratorFromAlias::class => \Siren\Engagements\Core\Interfaces\CouponCodeLocator::class,
            \Siren\Engagements\Core\Services\AliasCouponCodeHolder::class => \Siren\Engagements\Core\Interfaces\CouponCodeHolder::class,
        ];
    }


    public function getFacades(): array
    {
        return [
            Engagements::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            EngagementResolverRegistryInitiated::class => RegisterCoreEngagementResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterEngagementFieldStrategies::class,
            ProgramEligibilityResolverRegistryInitiated::class => RegisterCoreProgramEligibilityResolvers::class,
            EngagementCalculationRegistryInitiated::class => RegisterCoreEngagementCalculations::class,
        ];
    }
}
