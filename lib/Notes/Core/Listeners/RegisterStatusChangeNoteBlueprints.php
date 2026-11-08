<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Support\NoteWording;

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

        // A note stores the status before and after the change when it is
        // written. An older note has neither, and reads without them. The
        // "by" says who acted, and reads "the system" when no member did.
        $event->addNote('obligation_status_changed', fn(array $data) => 'Obligation #{obligationId} status changed' . (new NoteWording($data))->statusChange() . (new NoteWording($data))->obligationBecause());
        $event->addNote('collaborator_status_changed', fn(array $data) => 'Collaborator status changed' . (new NoteWording($data))->statusChange() . (new NoteWording($data))->by());
        $event->addNote('program_status_changed', fn(array $data) => 'Program {programName} status changed' . (new NoteWording($data))->statusChange() . (new NoteWording($data))->by());
        $event->addNote('distributor_status_changed', fn(array $data) => 'Distributor {distributorName} status changed' . (new NoteWording($data))->statusChange() . (new NoteWording($data))->by());
        $event->addNote('conversion_pending', fn(array $data) => '{conversionName} marked as pending' . (new NoteWording($data))->by());
    }
}
