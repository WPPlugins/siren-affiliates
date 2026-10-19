<?php

namespace Siren\Fulfillments\Core\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\PayoutPaid;
use Siren\Fulfillments\Core\Models\Payout;

/**
 * Owns the "mark a set of payouts paid or unpaid" bulk operation, including the
 * parts that are more than a plain status write: each action also touches
 * `datePaid`, only mutates a payout whose status actually changes, and marking
 * paid broadcasts {@see PayoutPaid} so the payout-notification chain runs.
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
    /** @var int[] */
    protected array $skippedHeld = [];

    protected PayoutDatastore $datastore;
    protected DateFormatterService $dateFormatterService;
    protected EventStrategy $event;
    protected LoggerStrategy $logger;

    public function __construct(
        PayoutDatastore      $datastore,
        DateFormatterService $dateFormatterService,
        EventStrategy        $event,
        LoggerStrategy       $logger
    ) {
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
     * A held payout is never marked paid. {@see skippedHeld()} names the
     * ones the last call left out for that reason.
     *
     * @param array<int|string> $ids
     * @return int Number of payouts changed.
     */
    public function apply(string $action, array $ids): int
    {
        $affected = 0;
        $this->skippedHeld = [];

        foreach ($ids as $id) {
            try {
                $payout = $this->datastore->find((int) $id);

                if (!$payout instanceof Payout) {
                    continue;
                }

                // A store credit payout a store's migration brought waits
                // for an org admin to approve the store's imported store
                // credit. Nobody marks it paid before.
                if ($action === 'markPaid' && $payout->getHeldForProperty() !== null) {
                    $this->skippedHeld[] = (int) $id;
                    continue;
                }

                if ($action === 'markPaid' && $payout->getStatus() !== 'paid') {
                    $this->datastore->update((int) $id, [
                        'status' => 'paid',
                        'datePaid' => $this->dateFormatterService->getDateStringOrNull(new DateTime()),
                        // A failed automatic attempt no longer describes
                        // this payout once an admin has settled it by hand.
                        'failureReason' => null,
                        'dateFailed' => null,
                    ]);
                    $this->event->broadcast(new PayoutPaid($payout));
                    $affected++;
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

    /**
     * The payouts the last {@see apply()} left unpaid because a store's
     * migration brought them and its imported store credit waits for
     * approval.
     *
     * @return int[]
     */
    public function skippedHeld(): array
    {
        return $this->skippedHeld;
    }
}
