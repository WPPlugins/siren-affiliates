<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * Registers note blueprint templates for status-change activity events.
 *
 * Separated from RegisterCoreNoteBlueprints to keep the core set stable
 * while allowing status-change notes to be added independently.
 *
 * @see \Siren\Notes\Core\Datastores\NoteBlueprintProvider::processNoteContent()
 * @see \Siren\Notes\Core\Listeners\RegisterCoreNoteBlueprints
 */
class RegisterStatusChangeNoteBlueprints implements CanHandle
{
    /**
     * Registers blueprint templates for entity status changes.
     *
     * @param Event $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof NoteBlueprintRegistryInitiated) {
            return;
        }

        $event->addNote('obligation_status_changed', fn(array $data) => 'Obligation #{obligationId} status changed to {newStatus}');
        $event->addNote('collaborator_status_changed', fn(array $data) => 'Collaborator status changed to {newStatus}');
        $event->addNote('program_status_changed', fn(array $data) => 'Program {programName} status changed to {newStatus}');
        $event->addNote('distributor_status_changed', fn(array $data) => 'Distributor {distributorName} status changed to {newStatus}');
        $event->addNote('conversion_pending', fn(array $data) => 'Conversion #{conversionId} marked as pending');
    }
}
