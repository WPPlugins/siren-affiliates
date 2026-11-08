<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\HistoricalWriteScope;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Moves the obligations that hold the retired `pending` status to `approved`,
 * the one status fulfillment generation pays.
 *
 * An obligation used to be `pending` when its conversion was approved and
 * `approved` when a merchant approved it by hand, and only `pending` was paid.
 * Now `approved` is the one payable status, so:
 *
 * - a stored `pending` obligation becomes `approved`,
 * - an obligation linked to a payout becomes `complete`, whichever of the two
 *   statuses it held, since it is in that payout. That covers an obligation
 *   approved by hand after it was paid, which the old Approve action flipped
 *   from `complete` to `approved`.
 *
 * Each move is broadcast as a status change, so the balances and earnings kept
 * per collaborator follow the obligation out of its old bucket. The work goes
 * in batches, and running it again finds nothing left to move.
 *
 * @see \Siren\Obligations\Database\Service\UpgradeRoutines\RetirePendingObligations
 */
class PendingObligationRetirement
{
    /** The status this service retires. It is no longer a member of {@see ObligationStatuses}. */
    public const RETIRED = 'pending';

    /** How many obligations one query reads. */
    protected const BATCH = 200;

    public function __construct(
        protected ObligationDatastore $obligations,
        protected ObligationStatusBroadcaster $broadcaster,
        protected LoggerStrategy $logger,
        protected HistoricalWriteScope $historicalWrites
    ) {
    }

    /**
     * Moves every obligation in the store that needs it.
     *
     * @return array{approved: int, complete: int} How many obligations became each status.
     */
    public function run(): array
    {
        $counts = ['approved' => 0, 'complete' => 0];

        // Approved and in a payout: the payout holds it, so it is complete.
        $this->move(
            [
                ['column' => 'status', 'operator' => '=', 'value' => ObligationStatuses::Approved],
                ['column' => 'payoutId', 'operator' => '>', 'value' => 0],
            ],
            $counts
        );

        // Pending: approved, or complete when a payout holds it.
        $this->move(
            [
                ['column' => 'status', 'operator' => '=', 'value' => self::RETIRED],
            ],
            $counts
        );

        if ($counts['approved'] + $counts['complete'] > 0) {
            $this->logger->info(sprintf(
                'Retired the pending obligation status: %d became approved and %d became complete.',
                $counts['approved'],
                $counts['complete']
            ));
        }

        return $counts;
    }

    /**
     * Moves the obligations a query matches, one batch after another. A
     * moved obligation no longer matches, so each read starts at the top. A
     * batch that moved nothing ends the loop, so an obligation that cannot be
     * written is left for the next run and does not hold this one.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @param array{approved: int, complete: int} $counts
     */
    protected function move(array $conditions, array &$counts): void
    {
        do {
            $moved = 0;

            foreach ($this->read($conditions) as $obligation) {
                $status = (int) $obligation->getPayoutId() !== 0
                    ? ObligationStatuses::Complete
                    : ObligationStatuses::Approved;

                if ($status === $obligation->getStatus()) {
                    continue;
                }

                // The move rewrites history, so no listener stamps a note dated today on it.
                $didMove = $this->historicalWrites->run(function () use ($obligation, $status): bool {
                    try {
                        $this->obligations->update($obligation->getId(), ['status' => $status]);
                    } catch (RecordNotFoundException $e) {
                        // Deleted since it was read. Nothing to move.
                        return false;
                    } catch (DatastoreErrorException $e) {
                        $this->logger->logException($e);
                        return false;
                    }

                    $this->broadcaster->broadcastIfChanged($obligation->getId(), $status, $obligation->getStatus());

                    return true;
                });

                if (! $didMove) {
                    continue;
                }

                $counts[$status]++;
                $moved++;
            }
        } while ($moved > 0);
    }

    /**
     * @param array<int, array{column: string, operator: string, value: mixed}> $conditions
     * @return Obligation[]
     */
    protected function read(array $conditions): array
    {
        try {
            /** @var Obligation[] $found */
            $found = $this->obligations->andWhere($conditions, self::BATCH);

            return $found;
        } catch (RecordNotFoundException $e) {
            return [];
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install), and a new table
            // holds no obligations.
            return [];
        }
    }
}
