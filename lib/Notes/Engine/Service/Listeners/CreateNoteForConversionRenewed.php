<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a subscription conversion is renewed.
 *
 * Captures the renewing transaction and the collaborators of the original engagements
 * so the renewal appears in each affected entity's timeline.
 *
 * @see \Siren\Conversions\Core\Events\ConversionRenewed
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForConversionRenewed implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ConversionRenewed $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $transaction = $event->getTransaction();

        $sources = [
            ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'],
        ];

        $seenCollaborators = [];
        foreach ($event->getOriginalEngagements() as $engagement) {
            $sources[] = ['sourceId' => $engagement->getId(), 'sourceType' => 'engagement'];
            $collaboratorId = $engagement->getCollaboratorId();
            if (!isset($seenCollaborators[$collaboratorId])) {
                $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
                $seenCollaborators[$collaboratorId] = true;
            }
        }

        try {
            $this->noteCreateService->createNote(
                'conversion_renewed',
                'transaction',
                $transaction->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
