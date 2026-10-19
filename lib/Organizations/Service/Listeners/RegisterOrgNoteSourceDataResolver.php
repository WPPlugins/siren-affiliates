<?php

namespace Siren\Organizations\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore;

/**
 * Adds an 'org' sourceType resolver to the note source-data registry.
 *
 * Lives in Organizations\Service so it's only registered by
 * {@see \Siren\Organizations\Service\Initializer} — which is only loaded in
 * the SaaS application. WordPress builds (Lite, Essentials) never reach
 * this code, and so never try to autowire an OrgDatastore binding they
 * don't have.
 */
class RegisterOrgNoteSourceDataResolver implements CanHandle
{
    public function __construct(
        protected OrgDatastore $orgDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param NoteSourceDataResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addResolver('org', function (int $id): array {
            try {
                /** @var \Siren\Organizations\Core\Models\Org $o */
                $o = $this->orgDatastore->find($id);
                return [
                    'orgId' => $o->getId(),
                    'orgName' => $o->getName(),
                    'orgSlug' => $o->getSlug(),
                ];
            } catch (RecordNotFoundException $e) {
                // The record is gone. There is nothing to add to the note, and
                // nothing failed, so nothing is logged.
                return [];
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                return [];
            }
        });
    }
}
