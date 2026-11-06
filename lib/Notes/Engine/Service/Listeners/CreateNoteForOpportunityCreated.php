<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Opportunities\Core\Events\OpportunityCreated;
use Throwable;

/** @implements CanHandle<OpportunityCreated> */
class CreateNoteForOpportunityCreated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        $opportunity = $event->getOpportunity();

        try {
            $this->noteCreateService->createNote(
                'opportunity_created',
                'opportunity',
                $opportunity->getId(),
                [['sourceId' => $opportunity->getId(), 'sourceType' => 'opportunity']]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
