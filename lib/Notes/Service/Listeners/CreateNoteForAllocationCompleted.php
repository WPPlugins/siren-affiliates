<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore;
use Siren\Distributions\Core\Events\AllocationCompleted;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when an allocation is completed.
 *
 * Allocations are a junction between distributions and obligations and have no
 * single integer identity, so we record the parent distribution and the
 * obligation as note sources (the allocation itself isn't a queryable timeline).
 * We also resolve the distribution to pull its distributorId so the note surfaces
 * on the distributor's activity drawer.
 *
 * @see \Siren\Distributions\Core\Events\AllocationCompleted
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForAllocationCompleted implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected DistributionDatastore $distributionDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param AllocationCompleted $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $allocation = $event->getAllocation();

        $sources = [
            ['sourceId' => $allocation->getDistributionId(), 'sourceType' => 'distribution'],
            ['sourceId' => $allocation->getObligationId(), 'sourceType' => 'obligation'],
        ];

        try {
            $distribution = $this->distributionDatastore->find($allocation->getDistributionId());
            $sources[] = ['sourceId' => $distribution->getDistributorId(), 'sourceType' => 'distributor'];
        } catch (Throwable $e) {
            // Distribution lookup failure is non-fatal — still create the note
            // with obligation + distribution sources.
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }

        try {
            $this->noteCreateService->createNote(
                'allocation_completed',
                'obligation',
                $allocation->getObligationId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }
}
