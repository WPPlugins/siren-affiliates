<?php

namespace Siren\Reporting\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Reporting\Core\Interfaces\CollaboratorBalanceDatastore;
use Siren\Reporting\Core\Models\CollaboratorBalance;

/**
 * Brings a collaborator's balance bucket to the sum its obligations give.
 *
 * {@see \Siren\Reporting\Engine\Service\Listeners\UpdateBalanceOnObligationChange}
 * calls this from every obligation lifecycle event. It also lives in this
 * domain's Service layer, rather than only its Engine package, so code
 * outside Reporting can call it without reaching into the engine directly
 * (see docs/architecture/package-split.md) — a migration or a repair that
 * lands obligations without broadcasting those events is the other caller.
 */
class RecalculateCollaboratorBalanceService
{
    /** How often a balance is rewritten when its sum moves under it. */
    protected const MAX_ATTEMPTS = 3;

    public function __construct(
        protected ObligationDatastore $obligationDatastore,
        protected CollaboratorBalanceDatastore $balanceDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Recalculate the balance for a specific collaborator/currency/status combination.
     *
     * @return bool Whether the balance was written. A failure is logged.
     */
    public function recalculateBalance(int $collaboratorId, string $currency, string $status): bool
    {
        try {
            // The balance is the sum of the obligations in this bucket, read
            // and then written. Two changes arriving together can write in
            // the other order than they read, which leaves the older sum in
            // place. So after writing, the sum is read once more, and when it
            // has moved the balance is written again. The request that writes
            // last always checks after its write, so the row ends on the sum
            // of everything that was committed.
            for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
                $total = $this->sumObligations($collaboratorId, $currency, $status);

                $this->writeBalance($collaboratorId, $currency, $status, $total);

                if ($this->sumObligations($collaboratorId, $currency, $status) === $total) {
                    return true;
                }
            }

            return true;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return false;
        }
    }

    /**
     * Whether the stored balance already holds the sum of its obligations. A
     * bucket with no obligations and no row is current.
     *
     * @throws DatastoreErrorException
     */
    public function isCurrent(int $collaboratorId, string $currency, string $status): bool
    {
        $total = $this->sumObligations($collaboratorId, $currency, $status);
        $balance = $this->findBalance($collaboratorId, $currency, $status);

        return $balance === null ? $total === 0 : $balance->getTotalValue() === $total;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function sumObligations(int $collaboratorId, string $currency, string $status): int
    {
        $obligations = $this->obligationDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'awardType', 'operator' => '=', 'value' => $currency],
            ['column' => 'status', 'operator' => '=', 'value' => $status],
        ]);

        $total = 0;
        foreach ($obligations as $obligation) {
            /** @var Obligation $obligation */
            if ($obligation->isFromTestSale()) {
                continue;
            }

            $total += $obligation->getValue();
        }

        return $total;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function writeBalance(int $collaboratorId, string $currency, string $status, int $total): void
    {
        $balance = $this->findBalance($collaboratorId, $currency, $status);

        if ($balance === null) {
            try {
                $this->balanceDatastore->create([
                    'collaboratorId' => $collaboratorId,
                    'currency' => $currency,
                    'status' => $status,
                    'totalValue' => $total,
                ]);

                return;
            } catch (DatastoreErrorException $e) {
                if (!$e instanceof DuplicateEntryException && !DuplicateKeyError::matches($e)) {
                    throw $e;
                }
            }

            // Another request created the row between the look and the
            // insert. Write this total to that row, and do not drop it.
            $balance = $this->findBalance($collaboratorId, $currency, $status);

            if ($balance === null) {
                throw new DatastoreErrorException('The balance could not be read back after a duplicate-key error.');
            }
        }

        $this->balanceDatastore->update($balance->getId(), [
            'totalValue' => $total,
        ]);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findBalance(int $collaboratorId, string $currency, string $status): ?CollaboratorBalance
    {
        $balances = $this->balanceDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'currency', 'operator' => '=', 'value' => $currency],
            ['column' => 'status', 'operator' => '=', 'value' => $status],
        ]);

        $balance = $balances[0] ?? null;

        return $balance instanceof CollaboratorBalance ? $balance : null;
    }
}
