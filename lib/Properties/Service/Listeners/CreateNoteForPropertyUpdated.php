<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\PropertyUpdated;
use Throwable;

/**
 * Records a change to a Property's name or address in its own activity.
 *
 * @see \Siren\Properties\Core\Events\PropertyUpdated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PropertyUpdated>
 */
class CreateNoteForPropertyUpdated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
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
                [['sourceId' => $event->propertyId, 'sourceType' => 'property']]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
