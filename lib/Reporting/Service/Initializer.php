<?php

namespace Siren\Reporting\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Reporting\Core\Datastores\ConnectionHealth\ConnectionHealthDatastore;
use Siren\Reporting\Core\Interfaces\ConnectionHealthDatastore as ConnectionHealthDatastoreInterface;
use Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod\CollaboratorActivityPeriodDatastore;
use Siren\Reporting\Core\Datastores\CollaboratorBalance\CollaboratorBalanceDatastore;
use Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod\CollaboratorEarningsPeriodDatastore;
use Siren\Reporting\Core\Datastores\CollaboratorStanding\CollaboratorStandingDatastore;
use Siren\Reporting\Core\Interfaces\CollaboratorActivityPeriodDatastore as CollaboratorActivityPeriodDatastoreInterface;
use Siren\Reporting\Core\Interfaces\CollaboratorBalanceDatastore as CollaboratorBalanceDatastoreInterface;
use Siren\Reporting\Core\Interfaces\CollaboratorEarningsPeriodDatastore as CollaboratorEarningsPeriodDatastoreInterface;
use Siren\Reporting\Core\Interfaces\CollaboratorStandingDatastore as CollaboratorStandingDatastoreInterface;

/**
 * The Service half of the Reporting contracts package: the reporting
 * datastores over whichever storage the build binds. Siren Cloud's schedule
 * runs the hourly scan of every connection, and Cloud registers its handler
 * in its own initializers.
 *
 * Storage, engine and routes are their own packages. See
 * docs/architecture/package-split.md.
 */
final class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            CollaboratorBalanceDatastore::class => CollaboratorBalanceDatastoreInterface::class,
            CollaboratorEarningsPeriodDatastore::class => CollaboratorEarningsPeriodDatastoreInterface::class,
            CollaboratorActivityPeriodDatastore::class => CollaboratorActivityPeriodDatastoreInterface::class,
            CollaboratorStandingDatastore::class => CollaboratorStandingDatastoreInterface::class,
            ConnectionHealthDatastore::class => ConnectionHealthDatastoreInterface::class,
        ];
    }
}
