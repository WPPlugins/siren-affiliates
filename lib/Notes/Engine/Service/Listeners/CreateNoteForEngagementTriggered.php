<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Engagements\Core\Events\EngagementsTriggered;
use Siren\Notes\Core\Services\NoteCreateService;
use Throwable;

/** @implements CanHandle<EngagementsTriggered> */
class CreateNoteForEngagementTriggered implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        foreach ($event->getEngagements() as $engagement) {
            try {
                $this->noteCreateService->createNote(
                    'engagement_triggered',
                    'engagement',
                    $engagement->getId(),
                    [
                        ['sourceId' => $engagement->getId(), 'sourceType' => 'engagement'],
                        ['sourceId' => $engagement->getOpportunityId(), 'sourceType' => 'opportunity'],
                        ['sourceId' => $engagement->getCollaboratorId(), 'sourceType' => 'collaborator'],
                        ['sourceId' => $engagement->getProgramId(), 'sourceType' => 'program'],
                    ]
                );
            } catch (Throwable $e) {
                $this->logger->error($e->getMessage(), ['exception' => $e]);
            }
        }
    }
}
