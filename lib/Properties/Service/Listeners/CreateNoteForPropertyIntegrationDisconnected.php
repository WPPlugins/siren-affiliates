<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\PropertyIntegrationDisconnected;
use Throwable;

/**
 * Records an integration disconnecting from a Property.
 *
 * Stores the integration's name with the note.
 *
 * @see \Siren\Properties\Core\Events\PropertyIntegrationDisconnected
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PropertyIntegrationDisconnected>
 */
class CreateNoteForPropertyIntegrationDisconnected implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PropertyIntegrationDisconnected $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                $event->mode === InboundMode::TEST
                    ? RegisterPropertyActivityNoteBlueprints::INTEGRATION_TEST_DISCONNECTED
                    : RegisterPropertyActivityNoteBlueprints::INTEGRATION_DISCONNECTED,
                'property',
                $event->propertyId,
                [['sourceId' => $event->propertyId, 'sourceType' => 'property']],
                ['integration' => $event->sourceLabel]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
