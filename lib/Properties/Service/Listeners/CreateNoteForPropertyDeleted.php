<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Properties\Core\Events\PropertyDeleted;
use Throwable;

/**
 * Records a Property's deletion in its own activity.
 *
 * The Property's name is stored with the note, since the row it would be
 * read from is gone.
 *
 * Names the member whose request made the change ({@see ActingMember::detailsOrSystem()}).
 * Properties exist only on Siren Cloud, where an API key, a connected site and
 * a webhook sign in no member, so a change with no member behind it reads as
 * the system's.
 *
 * @see \Siren\Properties\Core\Events\PropertyDeleted
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PropertyDeleted>
 */
class CreateNoteForPropertyDeleted implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PropertyDeleted $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::PROPERTY_DELETED,
                'property',
                $event->propertyId,
                [['sourceId' => $event->propertyId, 'sourceType' => 'property'], ...$this->member->sources()],
                ['propertyName' => $event->name] + $this->member->detailsOrSystem()
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
