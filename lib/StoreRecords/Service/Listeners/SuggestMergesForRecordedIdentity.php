<?php

namespace Siren\StoreRecords\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\StoreRecords\Core\Events\StoreIdentityRecorded;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKinds;
use Siren\StoreRecords\Service\Services\MergeSuggestionService;
use Throwable;

/**
 * Updates a record's merge suggestions when one of its identities is new,
 * renamed or restored, for every kind. It reads only Siren's own rows.
 *
 * A failure here never undoes the identity: the suggestions are a hint, and
 * the backfill fills in anything missed.
 *
 * @implements CanHandle<StoreIdentityRecorded>
 */
class SuggestMergesForRecordedIdentity implements CanHandle
{
    public function __construct(
        protected StoreRecordKinds $kinds,
        protected MergeSuggestionService $suggestions,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param StoreIdentityRecorded $event
     */
    public function handle(Event $event): void
    {
        $outcome = $event->getOutcome();
        $recordId = $outcome->recordId();
        $kind = $this->kinds->get($event->getKind());

        if ($kind === null || $recordId === null) {
            return;
        }

        if (!$outcome->isNewIdentity() && $outcome->changedValues() === [] && !$outcome->wasRestored()) {
            return;
        }

        try {
            $this->suggestions->refresh($kind, $recordId);
        } catch (Throwable $e) {
            $this->logger->warning('Siren could not update the merge suggestions for a record.', [
                'kind' => $event->getKind(),
                'recordId' => $recordId,
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
