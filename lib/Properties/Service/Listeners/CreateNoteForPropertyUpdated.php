<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Properties\Core\Events\PropertyUpdated;
use Throwable;

/**
 * Records a change to a Property's name or address in its own activity.
 *
 * Names the member whose request made the change ({@see ActingMember::detailsOrSystem()}).
 * Properties exist only on Siren Cloud, where an API key, a connected site and
 * a webhook sign in no member, so a change with no member behind it reads as
 * the system's.
 *
 * @see \Siren\Properties\Core\Events\PropertyUpdated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PropertyUpdated>
 */
class CreateNoteForPropertyUpdated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PropertyUpdated $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::PROPERTY_UPDATED,
                'property',
                $event->propertyId,
                [['sourceId' => $event->propertyId, 'sourceType' => 'property'], ...$this->member->sources()],
                $this->member->detailsOrSystem()
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
