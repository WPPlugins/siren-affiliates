<?php

namespace Siren\TermsAcceptances\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\Interfaces\TermsAcceptanceDatastore as TermsAcceptanceDatastoreInterface;
use Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\Interfaces\TermsAcceptanceDatastoreHandler;
use Siren\TermsAcceptances\Core\Datastores\TermsAcceptance\TermsAcceptanceDatastore;
use Siren\TermsAcceptances\Core\Interfaces\TermsVersionProvider;
use Siren\TermsAcceptances\Service\Datastores\TermsAcceptance\TermsAcceptanceDatabaseDatastoreHandler;
use Siren\TermsAcceptances\Service\Providers\EnvironmentTermsVersionProvider;

/**
 * Siren Cloud's record of who accepted the Terms of Service and Privacy
 * Policy. Loaded where the account endpoints load: Siren Cloud and the
 * integration harness.
 */
final class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            TermsAcceptanceDatabaseDatastoreHandler::class => TermsAcceptanceDatastoreHandler::class,
            TermsAcceptanceDatastore::class => TermsAcceptanceDatastoreInterface::class,
            EnvironmentTermsVersionProvider::class => TermsVersionProvider::class,
        ];
    }
}
