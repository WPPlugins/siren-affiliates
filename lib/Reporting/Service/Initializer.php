<?php

namespace Siren\Reporting\Service;

use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;
use Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod\CollaboratorActivityPeriodDatastore;
use Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod\Interfaces\CollaboratorActivityPeriodDatastoreHandler;
use Siren\Reporting\Core\Datastores\CollaboratorBalance\CollaboratorBalanceDatastore;
use Siren\Reporting\Core\Datastores\CollaboratorBalance\Interfaces\CollaboratorBalanceDatastoreHandler;
use Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod\CollaboratorEarningsPeriodDatastore;
use Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod\Interfaces\CollaboratorEarningsPeriodDatastoreHandler;
use Siren\Reporting\Core\Datastores\CollaboratorStanding\CollaboratorStandingDatastore;
use Siren\Reporting\Core\Datastores\CollaboratorStanding\Interfaces\CollaboratorStandingDatastoreHandler;
use Siren\Reporting\Core\Interfaces\CollaboratorActivityPeriodDatastore as CollaboratorActivityPeriodDatastoreInterface;
use Siren\Reporting\Core\Interfaces\CollaboratorBalanceDatastore as CollaboratorBalanceDatastoreInterface;
use Siren\Reporting\Core\Interfaces\CollaboratorEarningsPeriodDatastore as CollaboratorEarningsPeriodDatastoreInterface;
use Siren\Reporting\Core\Interfaces\CollaboratorStandingDatastore as CollaboratorStandingDatastoreInterface;
use Siren\Reporting\Service\Datastores\CollaboratorActivityPeriod\CollaboratorActivityPeriodDatabaseHandler;
use Siren\Reporting\Service\Datastores\CollaboratorBalance\CollaboratorBalanceDatabaseHandler;
use Siren\Reporting\Service\Datastores\CollaboratorEarningsPeriod\CollaboratorEarningsPeriodDatabaseHandler;
use Siren\Reporting\Service\Datastores\CollaboratorStanding\CollaboratorStandingDatabaseHandler;
use Siren\Reporting\Service\Listeners\UpdateActivityPeriodOnEngagementCreated;
use Siren\Reporting\Service\Listeners\UpdateBalanceOnObligationChange;
use Siren\Reporting\Service\Listeners\UpdateEarningsPeriodOnObligationChange;
use Siren\Reporting\Service\Rest\QueryReporting;
use Siren\Reporting\Service\UpgradeRoutines\InstallReportingService;

/**
 * Initializer for the Reporting Service layer.
 *
 * Registers all datastores, event listeners, and REST controllers
 * for the Reporting domain.
 */
final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasControllers, HasUpdates
{
    use HasSettableContainer;

    /**
     * Returns the REST controllers for the Reporting domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            QueryReporting::class,
        ];
    }

    /**
     * Returns the event listeners for the Reporting domain.
     *
     * All reporting aggregates are updated in real-time via event listeners
     * when the underlying data changes, avoiding batch computation overhead.
     *
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getListeners(): array
    {
        // The reporting aggregates must update on every signal that an
        // obligation has been created, completed, or had its status changed —
        // not just the REST surface. Internally-issued obligations (e.g. the
        // ones produced by a live transaction's auto-approval flow) bypass
        // ObligationActionEvent entirely, so listening only to that event
        // leaves the materialised balances stale.
        $obligationListeners = [
            UpdateBalanceOnObligationChange::class,
            UpdateEarningsPeriodOnObligationChange::class,
        ];

        return [
            ObligationActionEvent::class => $obligationListeners,
            ObligationIssued::class => $obligationListeners,
            ObligationCompleted::class => $obligationListeners,
            ObligationStatusChanged::class => $obligationListeners,
            EngagementsTriggered::class => UpdateActivityPeriodOnEngagementCreated::class,
        ];
    }

    /**
     * Returns the class definitions for the Reporting domain.
     *
     * Maps implementations to interfaces for dependency injection.
     *
     * @return array<class-string, class-string>
     */
    public function getClassDefinitions(): array
    {
        return [
            // Bind handlers to handler interfaces
            CollaboratorBalanceDatabaseHandler::class => CollaboratorBalanceDatastoreHandler::class,
            CollaboratorEarningsPeriodDatabaseHandler::class => CollaboratorEarningsPeriodDatastoreHandler::class,
            CollaboratorActivityPeriodDatabaseHandler::class => CollaboratorActivityPeriodDatastoreHandler::class,
            CollaboratorStandingDatabaseHandler::class => CollaboratorStandingDatastoreHandler::class,

            // Bind concrete datastores to datastore interfaces
            CollaboratorBalanceDatastore::class => CollaboratorBalanceDatastoreInterface::class,
            CollaboratorEarningsPeriodDatastore::class => CollaboratorEarningsPeriodDatastoreInterface::class,
            CollaboratorActivityPeriodDatastore::class => CollaboratorActivityPeriodDatastoreInterface::class,
            CollaboratorStandingDatastore::class => CollaboratorStandingDatastoreInterface::class,
        ];
    }

    /**
     * Returns the upgrade routines for the Reporting domain.
     *
     * @return array<class-string>
     */
    public function getRoutines(): array
    {
        return [
            InstallReportingService::class,
        ];
    }
}

