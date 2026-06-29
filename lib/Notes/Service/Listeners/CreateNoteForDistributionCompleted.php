<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Distributions\Core\Events\DistributionCompleted;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a distribution is completed.
 *
 * Captures the distribution as the sole note source. The Distribution model
 * does not currently expose a collaborator getter, so collaborator association
 * is left to the AllocationCompleted notes that link distribution → obligation.
 *
 * @see \Siren\Distributions\Core\Events\DistributionCompleted
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForDistributionCompleted implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param DistributionCompleted $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $distribution = $event->getDistribution();

        $sources = [
            ['sourceId' => $distribution->getId(), 'sourceType' => 'distribution'],
            ['sourceId' => $distribution->getDistributorId(), 'sourceType' => 'distributor'],
        ];

        try {
            $this->noteCreateService->createNote(
                'distribution_completed',
                'distribution',
                $distribution->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
