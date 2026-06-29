<?php

namespace Siren\Incentives\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Incentives\Core\Events\EngagementTypeValidationsInitiated;
use Siren\Incentives\Core\Events\IncentiveRegistryInitiated;
use Siren\Incentives\Core\Events\IncentiveResolverRegistryInitiated;
use Siren\Incentives\Core\Events\IncentiveValidationsInitiated;
use Siren\Incentives\Core\Events\TransactionFilterRegistryInitiated;
use Siren\Incentives\Core\Handlers\Interceptors\AttachSecondaryEngagementData;
use Siren\Incentives\Core\Handlers\Interceptors\BindCollaboratorToPrograms;
use Siren\Incentives\Core\Handlers\Interceptors\SaveActiveConversionTypes;
use Siren\Incentives\Core\Handlers\Interceptors\SaveEngagementTypes;
use Siren\Incentives\Core\Handlers\Interceptors\SaveExpirationTime;
use Siren\Incentives\Core\Handlers\Interceptors\SaveLineItemFilters;
use Siren\Incentives\Core\Handlers\Interceptors\SaveTransactionCompilers;
use Siren\Incentives\Core\Handlers\Interceptors\SetAutoApproveConfig;
use Siren\Incentives\Core\Handlers\Interceptors\SetFixedPerProductIncentiveTypeMeta;
use Siren\Incentives\Core\Handlers\Interceptors\SetFixedPerTransactionIncentiveTypeMeta;
use Siren\Incentives\Core\Handlers\Interceptors\SetLeadIncentiveTypeMeta;
use Siren\Incentives\Core\Handlers\Interceptors\SetPercentageIncentiveTypeMeta;
use Siren\Incentives\Core\Handlers\RegisterCoreIncentiveResolvers;
use Siren\Incentives\Core\Handlers\RegisterCoreIncentives;
use Siren\Incentives\Core\Handlers\RegisterCoreTransactionDetailFilters;
use Siren\Incentives\Core\Handlers\Validations\RegisterSaleFixedPerProductValidations;
use Siren\Incentives\Core\Handlers\Validations\RegisterSaleFixedPerTransactionValidations;
use Siren\Incentives\Core\Handlers\Validations\RegisterSaleTransactionPercentageValidations;

class Initializer implements HasListeners
{
    public function getListeners(): array
    {
        return [
            IncentiveRegistryInitiated::class => RegisterCoreIncentives::class,
            IncentiveResolverRegistryInitiated::class => RegisterCoreIncentiveResolvers::class,
            TransactionFilterRegistryInitiated::class => RegisterCoreTransactionDetailFilters::class,

            // Validations
            IncentiveValidationsInitiated::class => [
                RegisterSaleFixedPerProductValidations::class,
                RegisterSaleFixedPerTransactionValidations::class,
                RegisterSaleTransactionPercentageValidations::class,
            ],

            // Interceptors
            ProgramActionEvent::class => [
                SetFixedPerProductIncentiveTypeMeta::class,
                SetFixedPerTransactionIncentiveTypeMeta::class,
                SetPercentageIncentiveTypeMeta::class,
                SetLeadIncentiveTypeMeta::class,
                SetAutoApproveConfig::class,
                SaveEngagementTypes::class,
                SaveExpirationTime::class,
                SaveTransactionCompilers::class,
                SaveActiveConversionTypes::class,
                SaveLineItemFilters::class,
                AttachSecondaryEngagementData::class,
            ],

            // Interceptors
            CollaboratorActionEvent::class => [
                BindCollaboratorToPrograms::class,
            ],

            // Engagement Type Validations
            // (Per-engagement-type validation now happens inside
            // SaveEngagementTypes — each engagement's calculationType is
            // looked up in the registry and its getRequiredArgs() drives
            // validation, replacing the per-strategy validation handlers.
            // The EngagementTypeValidationsInitiated event remains as a
            // listener seam for future tier-specific validation needs.)
        ];
    }
}
