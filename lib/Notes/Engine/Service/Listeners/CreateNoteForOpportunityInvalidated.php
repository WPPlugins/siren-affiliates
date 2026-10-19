<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Opportunities\Core\Events\OpportunityInvalidated;

/**
 * Creates a note when an opportunity is invalidated.
 *
 * Captures the opportunity as the sole note source. Useful for debugging
 * "why didn't I get credit?" scenarios where a tracking link expired.
 *
 * @see \Siren\Opportunities\Core\Events\OpportunityInvalidated
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForOpportunityInvalidated implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param OpportunityInvalidated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $opportunity = $event->getOpportunity();

        $sources = [
            ['sourceId' => $opportunity->getId(), 'sourceType' => 'opportunity'],
        ];

        try {
            $this->noteCreateService->createNote(
                'opportunity_invalidated',
                'opportunity',
                $opportunity->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
