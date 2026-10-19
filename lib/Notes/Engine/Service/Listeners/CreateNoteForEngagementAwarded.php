<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Events\EngagementAwarded;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when an engagement is awarded.
 *
 * Captures the engagement, collaborator (resolved from engagement), program (resolved
 * from engagement), and originating transaction (when present) as note sources.
 *
 * @see \Siren\Engagements\Core\Events\EngagementAwarded
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForEngagementAwarded implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param EngagementAwarded $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $engagement = $event->getEngagement();
        $transaction = $event->getTransaction();

        $sources = [
            ['sourceId' => $engagement->getId(), 'sourceType' => 'engagement'],
            ['sourceId' => $engagement->getCollaboratorId(), 'sourceType' => 'collaborator'],
            ['sourceId' => $engagement->getProgramId(), 'sourceType' => 'program'],
        ];

        if ($transaction !== null) {
            $sources[] = ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'];
        }

        try {
            $this->noteCreateService->createNote(
                'engagement_awarded',
                'engagement',
                $engagement->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
