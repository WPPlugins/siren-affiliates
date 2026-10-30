<?php

namespace Siren\Utilities\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Utilities\Core\Datastores\Moment\Interfaces\MomentDatastore as MomentDatastoreInterface;
use Siren\Utilities\Core\Datastores\Moment\Interfaces\MomentDatastoreHandler;
use Siren\Utilities\Core\Datastores\Moment\MomentDatastore;
use Siren\Utilities\Core\Interfaces\MomentLedger;
use Siren\Utilities\Service\Services\MomentLedgerService;
use Siren\Utilities\Service\Datastores\Moment\MomentDatabaseDatastoreHandler;

/**
 * Binds the moment datastore on every edition, Lite included.
 *
 * Collaborators, conversions and payouts each announce their moments once
 * through {@see MomentLedger}, so every edition needs it.
 */
class MomentInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            MomentDatabaseDatastoreHandler::class => MomentDatastoreHandler::class,
            MomentDatastore::class => MomentDatastoreInterface::class,
            MomentLedgerService::class => MomentLedger::class,
        ];
    }
}
