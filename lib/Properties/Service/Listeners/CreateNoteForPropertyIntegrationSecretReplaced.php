<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\PropertyIntegrationSecretReplaced;
use Throwable;

/**
 * Records a new signing secret for a Property's integration.
 *
 * Stores the integration's name with the note. Never the secret.
 *
 * @see \Siren\Properties\Core\Events\PropertyIntegrationSecretReplaced
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PropertyIntegrationSecretReplaced>
 */
class CreateNoteForPropertyIntegrationSecretReplaced implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PropertyIntegrationSecretReplaced $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                $event->mode === InboundMode::TEST
                    ? RegisterPropertyActivityNoteBlueprints::INTEGRATION_TEST_SECRET_REPLACED
                    : RegisterPropertyActivityNoteBlueprints::INTEGRATION_SECRET_REPLACED,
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
