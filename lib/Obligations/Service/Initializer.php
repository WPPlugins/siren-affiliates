<?php

namespace Siren\Obligations\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore as ObligationDatastoreInterface;
use Siren\Obligations\Core\Datastores\Obligation\ObligationDatastore;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore as ObligationSupersessionDatastoreInterface;
use Siren\Obligations\Core\Datastores\ObligationSupersession\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Service\Listeners\RegisterExtendedObligationResolvers;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Obligations\Service\Listeners\RegisterObligationsUtilitiesCounts;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Collaborators\Core\Events\CollaboratorDeleted;
use Siren\Collaborators\Core\Events\CollaboratorStatusWritten;
use Siren\Obligations\Service\Listeners\CancelRewardsOfNeverActivePersonDeleted;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Obligations\Service\Listeners\CancelRewardsOfPersonTurnedAwayBeforeActive;
use Siren\Obligations\Service\Listeners\RegisterCancelRewardsEarnedBeforeActiveJobExecutor;
use Siren\Obligations\Service\Listeners\RememberRewardEarnedBeforeActive;

final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getListeners(): array
    {
        return [
            ObligationResolverRegistryInitiated::class => RegisterExtendedObligationResolvers::class,
            UtilitiesInfoRequested::class => [
                RegisterObligationsUtilitiesCounts::class,
            ],
            // A reward made for a person on their way in is remembered, and
            // cancelled if they are turned away before they were ever active.
            RecordCreated::class => RememberRewardEarnedBeforeActive::class,
            CollaboratorStatusWritten::class => CancelRewardsOfPersonTurnedAwayBeforeActive::class,
            // And cancelled once a person never active is deleted for good
            // or erased, after the delete can no longer fail.
            CollaboratorDeleted::class => CancelRewardsOfNeverActivePersonDeleted::class,
            JobExecutorRegistryInitiated::class => RegisterCancelRewardsEarnedBeforeActiveJobExecutor::class,
        ];
    }

    public function getClassDefinitions(): array
    {
        return [
            ObligationDatastore::class => ObligationDatastoreInterface::class,
            ObligationSupersessionDatastore::class => ObligationSupersessionDatastoreInterface::class,
        ];
    }
}
