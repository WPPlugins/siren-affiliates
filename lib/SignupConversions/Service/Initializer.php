<?php

namespace Siren\SignupConversions\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\SignupConversions\Core\Datastores\SignupConversion\Interfaces\SignupConversionDatastore as SignupConversionDatastoreInterface;
use Siren\SignupConversions\Core\Datastores\SignupConversion\Interfaces\SignupConversionDatastoreHandler;
use Siren\SignupConversions\Core\Datastores\SignupConversion\SignupConversionDatastore;
use Siren\SignupConversions\Service\Datastores\SignupConversion\SignupConversionDatabaseDatastoreHandler;

/**
 * Siren Cloud's record of self-serve signups and whether each was reported as
 * complete. Loaded where the account endpoints load: Siren Cloud and the
 * integration harness.
 */
final class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            SignupConversionDatabaseDatastoreHandler::class => SignupConversionDatastoreHandler::class,
            SignupConversionDatastore::class => SignupConversionDatastoreInterface::class,
        ];
    }
}
