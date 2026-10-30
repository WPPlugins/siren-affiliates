<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Programs\Core\Events\ProgramDeleted;
use Siren\Properties\Core\Datastores\ProgramProperty\Interfaces\ProgramPropertyDatastore;

/**
 * Removes a program's property links once the program is permanently
 * deleted, so no link is left naming a program that no longer exists.
 *
 * @implements CanHandle<ProgramDeleted>
 */
class RemoveDeletedProgramProperties implements CanHandle
{
    protected ProgramPropertyDatastore $programProperties;
    protected LoggerStrategy $logger;

    public function __construct(ProgramPropertyDatastore $programProperties, LoggerStrategy $logger)
    {
        $this->programProperties = $programProperties;
        $this->logger = $logger;
    }

    /**
     * @param ProgramDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            // @phpstan-ignore argument.type (the framework docblock declares the wrong shape)
            $this->programProperties->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $event->getProgramId()],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
