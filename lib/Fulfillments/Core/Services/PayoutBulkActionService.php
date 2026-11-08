<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Services\OccurredAtContext;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Fulfillments\Core\Events\PayoutSent;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Owns the "mark a set of payouts paid or unpaid" bulk operation, including the
 * parts that are more than a plain status write: each action also touches
 * `datePaid`, only mutates a payout whose status actually changes, and marking
 * paid broadcasts {@see PayoutPaid} so the payout-notification chain runs.
 *
 * Marking paid also announces {@see PayoutSent}, once per payout. A payout
 * marked unpaid and then paid again raises PayoutPaid again but is not
 * announced as sent a second time.
 *
 * This is deliberately not delegated to {@see \Siren\Core\Service\Services\StatusBulkActionService}:
 * that shared loop writes only `status` and has no per-record find/guard or event
 * broadcast, whereas each payout action here writes `datePaid` too, skips records
 * already in the target status, and (for markPaid) fires an event. Keeping the
 * orchestration here leaves the REST controller thin — read params, one call,
 * build the response — and lets any other caller mark payouts paid the same way.
 *
 * @see \Siren\Fulfillments\Rest\Service\PayoutBulkAction
 */
class PayoutBulkActionService
{
    protected PayoutDatastore $datastore;
    protected DateFormatterService $dateFormatterService;
    protected EventStrategy $event;
    protected LoggerStrategy $logger;
    protected PayoutSentAnnouncer $sent;

    public function __construct(
        PayoutDatastore      $datastore,
        DateFormatterService $dateFormatterService,
        EventStrategy        $event,
        LoggerStrategy       $logger,
        PayoutSentAnnouncer  $sent,
        protected ?CurrentMemberId $member = null
    ) {
        $this->sent = $sent;
        $this->datastore = $datastore;
        $this->dateFormatterService = $dateFormatterService;
        $this->event = $event;
        $this->logger = $logger;
    }

    /**
     * Applies a bulk payout action to the given ids, returning how many records
     * actually changed.
     *
     * `markPaid` sets status to `paid`, stamps `datePaid`, and broadcasts
     * {@see PayoutPaid}; `markUnpaid` sets status to `unpaid` and clears
     * `datePaid`. A payout already in the target status is left untouched.
     * Missing records are skipped; datastore errors are logged and the remaining
     * records still processed, so the count reflects records actually changed.
     *
     * @param array<int|string> $ids
     * @return int Number of payouts changed.
     */
    public function apply(string $action, array $ids): int
    {
        $affected = 0;

        foreach ($ids as $id) {
            try {
                $payout = $this->datastore->find((int) $id);

                if (!$payout instanceof Payout) {
                    continue;
                }

                if ($action === 'markPaid' && $payout->getStatus() !== 'paid') {
                    $this->datastore->update((int) $id, [
                        'status' => 'paid',
                        'datePaid' => $this->dateFormatterService->getDateStringOrNull(OccurredAtContext::recordNow()),
                        // A failed automatic attempt no longer describes
                        // this payout once an admin has settled it by hand.
                        'failureReason' => null,
                        'dateFailed' => null,
                        'waitingReason' => null,
                        'dateWaiting' => null,
                    ]);
                    $affected++;

                    // The payout as it stands now, paid. It is announced as
                    // sent the first time it is paid.
                    $paid = $this->datastore->find((int) $id);
                    $paid = $paid instanceof Payout ? $paid : $payout;
                    $this->event->broadcast(new PayoutPaid($paid, $this->member?->get()));
                    $this->sent->announce($paid);
                } elseif ($action === 'markUnpaid' && $payout->getStatus() !== 'unpaid') {
                    $this->datastore->update((int) $id, [
                        'status' => 'unpaid',
                        'datePaid' => null,
                        'failureReason' => null,
                        'dateFailed' => null,
                    ]);
                    $affected++;
                }
            } catch (RecordNotFoundException $e) {
                // Skip records that no longer exist.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $affected;
    }
}
