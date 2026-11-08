<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Support\HandwrittenNote;

/**
 * The sentences that go with a handwritten note. The text a member wrote is
 * stored apart from the sentence, in the note's body.
 *
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterHandwrittenNoteBlueprints implements CanHandle
{
    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addNote(HandwrittenNote::KEY, fn(array $data) => '{memberEmail} wrote:');
        $event->addNote(HandwrittenNote::DELETED_KEY, fn(array $data) => '{memberEmail} deleted a handwritten note.');
        $event->addNote(HandwrittenNote::DELETED_REASON_KEY, fn(array $data) => '{memberEmail} deleted a rejection reason.');
    }
}
