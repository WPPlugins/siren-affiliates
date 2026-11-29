<?php

namespace Siren\Transactions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Exceptions\RefundHistoryNotAnsweredException;
use Siren\Transactions\Core\Exceptions\RefundHistoryUnavailableException;
use Siren\Transactions\Core\Exceptions\TransactionRefundBusyException;
use Siren\Transactions\Core\Interfaces\HistoricalOrderRefunds;
use Siren\Transactions\Core\Interfaces\HistoricalRefundRepair;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Walks every sale of each order type the platform can read, a page at a
 * time, and fills in its earlier refunds ({@see HistoricalRefundRepair}).
 *
 * Where it stopped is kept in config, which on Siren Cloud belongs to the
 * org, so a run picks up where the last one left off and each org keeps its
 * own place. Each order type is marked done on its own, once its last page
 * is read. Every write is safe to repeat.
 *
 * A sale can be mapped under more than one order id, as a Stripe sale is
 * under its payment and its invoice. Each of its ids is tried in turn until
 * the platform can read one, and a page never splits one sale's ids: a full
 * page leaves its last sale for the next one.
 *
 * An order that fails is logged and passed over. A page whose platform did
 * not answer, or whose sale another refund held, keeps its place and is
 * read again. A database failure keeps the page too, until the same sale
 * has failed {@see self::MAX_STRIKES} times in a row, when that sale is
 * logged and passed over so one bad row never stops the rest. A platform
 * whose connection does not allow reading stops the run where it is,
 * unmarked, until it does.
 */
class RefundLineBackfill
{
    public const PAGE_SIZE = 50;

    public const CONFIG_TYPE = 'transactions';
    public const CONFIG_SUBTYPE = 'refundBackfill';

    /** When a run last began, for telling a live run from one that died. */
    public const HEARTBEAT_KEY = 'heartbeatAt';

    /** Set while the run waits for a connection to be saved. */
    public const PARKED_KEY = 'parked';

    /** How many times in a row one sale may fail its database writes before it is passed over. */
    public const MAX_STRIKES = 3;

    public function __construct(
        protected HistoricalOrderRefunds $history,
        protected HistoricalRefundRepair $repair,
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Whether every sale of every order type the platform reads now was gone
     * through. A platform that reads none is not done.
     */
    public function isDone(): bool
    {
        $types = $this->history->orderTypes();

        if ($types === []) {
            return false;
        }

        foreach ($types as $type) {
            if (!$this->isTypeDone($type)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the platform can be read now.
     */
    public function isReady(): bool
    {
        return $this->history->isReady();
    }

    /** Notes that a run is alive now. */
    public function beat(): void
    {
        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::HEARTBEAT_KEY, (string) time());
    }

    /** When a run last began, as a Unix time. Zero when none has. */
    public function lastBeat(): int
    {
        return (int) $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::HEARTBEAT_KEY, '0');
    }

    /**
     * Whether the run waits for a connection to be saved, rather than
     * asking again on a timer.
     */
    public function isParked(): bool
    {
        return $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::PARKED_KEY) === '1';
    }

    public function park(): void
    {
        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::PARKED_KEY, '1');
    }

    public function unpark(): void
    {
        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::PARKED_KEY, '0');
    }

    /**
     * Goes through one page of each order type's sales that is not done.
     *
     * `idle` says the platform reads no order type now, as when its plugin
     * is not active, so there is nothing to go through and nothing is done.
     *
     * @return array{done: bool, idle: bool, refunds: int, lineIds: int, failed: int}
     * @throws RefundHistoryUnavailableException When the connection does not allow reading. Nothing is marked.
     * @throws RefundHistoryNotAnsweredException When the platform did not answer. The page keeps its place.
     * @throws DatastoreErrorException When the database failed. The page keeps its place.
     */
    public function run(): array
    {
        $totals = ['done' => true, 'idle' => false, 'refunds' => 0, 'lineIds' => 0, 'failed' => 0];
        $types = $this->history->orderTypes();

        if ($types === []) {
            return ['done' => false, 'idle' => true] + $totals;
        }

        if (!$this->history->isReady()) {
            return ['done' => false] + $totals;
        }

        foreach ($types as $orderType) {
            if ($this->isTypeDone($orderType)) {
                continue;
            }

            $page = $this->page($orderType);
            $totals['done'] = $page['done'] && $totals['done'];
            $totals['refunds'] += $page['refunds'];
            $totals['lineIds'] += $page['lineIds'];
            $totals['failed'] += $page['failed'];

            if ($page['done']) {
                $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, 'done:' . $orderType, '1');
            }
        }

        return $totals;
    }

    /**
     * @return array{done: bool, refunds: int, lineIds: int, failed: int}
     * @throws RefundHistoryUnavailableException
     * @throws RefundHistoryNotAnsweredException
     * @throws DatastoreErrorException
     */
    protected function page(string $orderType): array
    {
        $cursorKey = 'after:' . $orderType;
        $after = (int) $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $cursorKey, '0');

        // Mapped by transaction, so a sale's ids sit together. The type is
        // matched as a prefix, since a store's sales carry its Property:
        // `stripe_order@property:7`.
        $rows = Rows::of($this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
            ['column' => 'externalType', 'operator' => 'LIKE', 'value' => $orderType . '%'],
            ['column' => 'localId', 'operator' => '>', 'value' => $after],
        ], self::PAGE_SIZE, null, 'localId', 'ASC'), Mapping::class);

        $bySale = [];

        foreach ($rows as $row) {
            $bySale[$row->getLocalId()][] = $row;
        }

        $full = count($rows) >= self::PAGE_SIZE;

        // The last sale of a full page may have more ids on the next one, so
        // it waits for that page, unless it fills this one alone.
        if ($full && count($bySale) > 1) {
            array_pop($bySale);
        }

        $refunds = 0;
        $lineIds = 0;
        $failed = 0;

        foreach ($bySale as $transactionId => $orders) {
            $transaction = $this->transaction((int) $transactionId);

            if ($transaction === null || $transaction->isTest()) {
                continue;
            }

            foreach ($orders as $order) {
                $orderId = trim((string) $order->getExternalId());

                try {
                    $history = $this->history->historyFor($order->getExternalType(), $orderId);

                    if ($history === null) {
                        continue;
                    }

                    $result = $this->repair->repair($transaction, $history);
                    $refunds += $result['refunds'];
                    $lineIds += $result['lineIds'];
                } catch (RefundHistoryUnavailableException|RefundHistoryNotAnsweredException $e) {
                    throw $e;
                } catch (TransactionRefundBusyException $e) {
                    // A live refund holds the sale. Its page is read again.
                    throw new RefundHistoryNotAnsweredException(\esc_html($e->getMessage()), 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                } catch (DatastoreErrorException $e) {
                    if ($this->strike($orderType, $transaction->getId()) < self::MAX_STRIKES) {
                        throw $e;
                    }

                    $failed++;
                    $this->logger->warning('The earlier refunds of an order kept failing to save, so it was passed over.', [
                        'transactionId' => $transaction->getId(),
                        'orderType' => $order->getExternalType(),
                        'orderId' => $orderId,
                        'error' => get_class($e),
                        'reason' => $e->getMessage(),
                        'tries' => self::MAX_STRIKES,
                    ]);
                } catch (\Throwable $e) {
                    $failed++;
                    $this->logger->warning('The earlier refunds of an order could not be filled in, so it was passed over.', [
                        'transactionId' => $transaction->getId(),
                        'orderType' => $order->getExternalType(),
                        'orderId' => $orderId,
                        'error' => get_class($e),
                        'reason' => $e->getMessage(),
                    ]);
                }

                break;
            }
        }

        if ($bySale !== []) {
            $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $cursorKey, (string) max(array_keys($bySale)));
        }

        if ((string) $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, 'strikes:' . $orderType, '') !== '') {
            $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, 'strikes:' . $orderType, '');
        }

        return ['done' => !$full, 'refunds' => $refunds, 'lineIds' => $lineIds, 'failed' => $failed];
    }

    /**
     * Counts one more database failure of this sale, in the saved progress,
     * and returns how many in a row it has had. A failure of another sale
     * starts the count again.
     */
    protected function strike(string $orderType, int $transactionId): int
    {
        $key = 'strikes:' . $orderType;
        $saved = explode(':', (string) $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $key, ''));
        $count = count($saved) === 2 && (int) $saved[0] === $transactionId ? (int) $saved[1] + 1 : 1;
        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $key, $transactionId . ':' . $count);

        return $count;
    }

    protected function isTypeDone(string $orderType): bool
    {
        return $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, 'done:' . $orderType) === '1';
    }

    protected function transaction(int $id): ?Transaction
    {
        try {
            $transaction = $this->transactions->find($id);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $transaction instanceof Transaction ? $transaction : null;
    }
}
