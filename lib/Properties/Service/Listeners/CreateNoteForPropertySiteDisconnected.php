<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Properties\Core\Events\PropertySiteDisconnected;
use Throwable;

/**
 * Records the WordPress site behind a Property disconnecting.
 *
 * @see \Siren\Properties\Core\Events\PropertySiteDisconnected
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PropertySiteDisconnected>
 */
class CreateNoteForPropertySiteDisconnected implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PropertySiteDisconnected $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                RegisterPropertyActivityNoteBlueprints::SITE_DISCONNECTED,
                'property',
                $event->propertyId,
                [['sourceId' => $event->propertyId, 'sourceType' => 'property']]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
