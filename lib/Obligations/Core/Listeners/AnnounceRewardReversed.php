<?php

namespace Siren\Obligations\Core\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Core\Events\RewardReversed;
use Siren\Obligations\Core\Interfaces\ObligationProperties;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Siren\StoreRecords\Core\Support\Rows;
use Throwable;

/**
 * Raises {@see \Siren\Obligations\Core\Events\RewardReversed} when a reward
 * that was draft, approved or complete is rejected.
 *
 * It acts on a status change to `rejected` from `draft`, `approved` or
 * `complete`, and on nothing else. A merchant moving a reward to the trash
 * (`cancelled`) or deleting it in bulk (`deleted`) is housekeeping on the
 * dashboard's records, not a decision about what the collaborator earned, so
 * it stays silent. The test's non-reversals pin both. A reward is only rejected from `complete`
 * while its payout has not been sent
 * ({@see \Siren\Obligations\Core\Services\ObligationBulkActionService::apply()}),
 * so the collaborator never got that money. It reads the obligation once, and skips it when:
 *
 * - it came from a test sale ({@see \Siren\Obligations\Core\Models\Obligation::isFromTestSale()}), or
 * - a supersession names it as replaced and names a replacement, since the
 *   collaborator still has a reward for that sale at its new amount.
 *
 * A supersession with no replacement (the new amount was nothing) is a
 * reversal. A status change with no previous status raises nothing. The
 * listener can trust the supersession record, because every status
 * broadcaster saves it first.
 *
 * It runs inside refunds, rejected conversions and bulk rejections, which
 * must never fail over what a listener does, so nothing it reads or raises
 * may throw out of {@see handle()}. An obligation that no longer exists logs a warning
 * with `obligationId` and raises nothing. A datastore failure logs an error
 * with `obligationId` and the failure's message, and raises nothing. A
 * listener of `RewardReversed` that throws is logged the same way, as an
 * error with `obligationId`, and the rejection stands. A failure here is
 * final, since nothing raises the event again.
 *
 * @implements CanHandle<ObligationStatusChanged>
 */
class AnnounceRewardReversed implements CanHandle
{
    /** The statuses a reward can be rejected from: draft, approved or complete. */
    protected const FROM = [ObligationStatuses::Draft, ObligationStatuses::Approved, ObligationStatuses::Complete];

    public function __construct(
        protected ObligationDatastore $obligations,
        protected ObligationSupersessionDatastore $supersessions,
        protected ObligationProperties $properties,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param ObligationStatusChanged $event
     */
    public function handle(Event $event): void
    {
        if ($event->getNewStatus() !== ObligationStatuses::Rejected || !in_array($event->getPreviousStatus(), self::FROM, true)) {
            return;
        }

        $obligationId = $event->getObligationId();

        try {
            $obligation = $this->obligations->find($obligationId);

            if (!$obligation instanceof Obligation) {
                $this->logger->error('The reward store gave back something other than a reward, so its reversal was not announced.', ['obligationId' => $obligationId, 'type' => get_debug_type($obligation)]);

                return;
            }

            if ($obligation->isFromTestSale() || $this->wasReplaced($obligation)) {
                return;
            }

            $propertyId = $this->properties->sharedBy([$obligationId]);
        } catch (RecordNotFoundException $e) {
            // Expected state: the reward was deleted before this ran.
            $this->logger->warning('A rejected reward is gone, so its reversal was not announced.', ['obligationId' => $obligationId]);

            return;
        } catch (DatastoreErrorException $e) {
            $this->logger->error('Siren could not read a rejected reward, so its reversal was not announced: ' . $e->getMessage(), ['obligationId' => $obligationId, 'exception' => $e]);

            return;
        }

        try {
            $this->events->broadcast(new RewardReversed($obligation->getCollaboratorId(), $obligation, $propertyId));
        } catch (Throwable $e) {
            $this->logger->error('A listener of a reward reversal failed, and the rejection stands: ' . $e->getMessage(), ['obligationId' => $obligationId, 'exception' => $e]);
        }
    }

    /**
     * Whether a new reward took the rejected one's place. A reward a
     * recalculation left nothing for has no replacement, so it is a reversal.
     *
     * @throws DatastoreErrorException
     */
    protected function wasReplaced(Obligation $obligation): bool
    {
        $rows = $this->supersessions->andWhere([
            ['column' => 'supersededObligationId', 'operator' => '=', 'value' => $obligation->getId()],
        ]);

        foreach (Rows::of($rows, ObligationSupersession::class) as $supersession) {
            if ($supersession->wasReplaced()) {
                return true;
            }
        }

        return false;
    }
}
