<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Inbound\Core\Enums\InboundMode;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Properties\Core\Events\PropertyIntegrationConnected;
use Throwable;

/**
 * Records an integration connecting to a Property, such as Stripe or Shopify.
 *
 * Stores the integration's name with the note. Never its token or secret.
 *
 * Names the member whose request made the change ({@see ActingMember::detailsOrSystem()}).
 * Properties exist only on Siren Cloud, where an API key, a connected site and
 * a webhook sign in no member, so a change with no member behind it reads as
 * the system's.
 *
 * @see \Siren\Properties\Core\Events\PropertyIntegrationConnected
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 * @implements CanHandle<PropertyIntegrationConnected>
 */
class CreateNoteForPropertyIntegrationConnected implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param PropertyIntegrationConnected $event
     */
    public function handle(Event $event): void
    {
        try {
            $this->noteCreateService->createNote(
                $event->mode === InboundMode::TEST
                    ? RegisterPropertyActivityNoteBlueprints::INTEGRATION_TEST_CONNECTED
                    : RegisterPropertyActivityNoteBlueprints::INTEGRATION_CONNECTED,
                'property',
                $event->propertyId,
                [['sourceId' => $event->propertyId, 'sourceType' => 'property'], ...$this->member->sources()],
                ['integration' => $event->sourceLabel] + $this->member->detailsOrSystem()
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
