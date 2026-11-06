<?php

namespace Siren\EmailConfirmations\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\ConfirmationWindowDatastore;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces\ConfirmationWindowDatastore as ConfirmationWindowDatastoreInterface;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces\ConfirmationWindowDatastoreHandler;
use Siren\EmailConfirmations\Service\Datastores\ConfirmationWindow\ConfirmationWindowDatabaseDatastoreHandler;
use Siren\EmailConfirmations\Service\Services\ConfirmationWindowOutreachGate;
use Siren\EmailConfirmations\Service\Services\DatastoreEmailConfirmationWindows;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;
use Siren\Users\Core\Interfaces\EmailConfirmationWindows;

/**
 * Accounts that start before their email address is confirmed: the window
 * they have to confirm it, and the gate that keeps their organization from
 * reaching people until they do.
 *
 * Loaded where accounts can start before confirming, Siren Cloud and the
 * integration harness, after the Users and Collaborators initializers whose
 * default bindings this replaces.
 */
final class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            ConfirmationWindowDatabaseDatastoreHandler::class => ConfirmationWindowDatastoreHandler::class,
            ConfirmationWindowDatastore::class => ConfirmationWindowDatastoreInterface::class,
            DatastoreEmailConfirmationWindows::class => EmailConfirmationWindows::class,
            ConfirmationWindowOutreachGate::class => OrganizationOutreachGate::class,
        ];
    }
}
