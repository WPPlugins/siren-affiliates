<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Coupons\Core\Interfaces\SaleCouponCodes;
use Siren\Customers\Service\Services\SaleOpportunity;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Records the coupon uses of every sale Siren recorded before it kept coupon
 * uses, as it records them on every sale since.
 *
 * Each sale's order is still in the store, kept under the sale's mapping
 * row, so the store is asked which codes the order used
 * ({@see SaleCouponCodes}), WooCommerce orders first and Easy Digital
 * Downloads orders next. Each code with a coupon record, whether or not a
 * collaborator holds it, becomes a use linked to the coupon, the store copy,
 * the sale and the sale's opportunity
 * ({@see SaleOpportunity}), dated when the sale was made
 * ({@see CouponUseRecorder::recordEarlierSale()}).
 *
 * It reads a few pages per run and keeps its place in each order type, so a
 * store with many orders is read over several runs and a run that stops
 * partway picks up where it left off. A test sale and a renewal are skipped
 * ({@see RenewalSales}), as the live path links uses to sales only. A sale
 * that already has its use keeps it, so running it again changes nothing,
 * and a sale whose uses can't be recorded is logged and skipped.
 * Where no store can be asked, as on Siren Cloud, it has nothing to read.
 */
class SaleCouponUseImport
{
    public const PAGE_SIZE = 100;

    /** How many pages one run reads, across every order type. */
    public const PAGES_PER_RUN = 5;

    public const CONFIG_TYPE = 'coupons';
    public const CONFIG_SUBTYPE = 'saleImport';
    public const COUNTS_KEY = 'counts';
    public const DONE_KEY = 'done';
    public const CURSOR_KEY_PREFIX = 'cursor:';

    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected SaleOpportunity $opportunities,
        protected SaleCouponCodes $codes,
        protected CouponUseRecorder $recorder,
        protected ConfigDatastore $configs,
        protected RenewalSales $renewals,
        protected LoggerStrategy $logger
    ) {
    }

    public function isDone(): bool
    {
        return $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::DONE_KEY) === '1';
    }

    /**
     * Reads the next pages of sales and records their uses.
     *
     * @return bool Whether every sale has been read.
     * @throws DatastoreErrorException
     */
    public function run(): bool
    {
        if ($this->isDone()) {
            return true;
        }

        $counts = $this->counts();
        $generation = $this->generation();
        $pages = 0;

        if ($this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::RULES_KEY) !== EarlierCouponUseQueue::RULES_VERSION) {
            // The sales read so far were read under an older rule, so this
            // pass starts from the first sale.
            foreach ($this->codes->orderTypes() as $orderType) {
                $this->configs->deleteConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::CURSOR_KEY_PREFIX . $orderType);
            }
            $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::RULES_KEY, EarlierCouponUseQueue::RULES_VERSION);
        }

        if ($this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::PASS_STARTED_KEY) === null) {
            $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::PASS_STARTED_KEY, EarlierCouponUseQueue::now());
        }

        foreach ($this->codes->orderTypes() as $orderType) {
            do {
                if ($pages >= self::PAGES_PER_RUN) {
                    $this->saveCounts($counts);

                    return false;
                }

                $pages++;
                $finished = $this->page($orderType, $counts, $generation);

                if ($finished === null) {
                    // A restart began while this run read its page. The
                    // restart's run reads every sale from the start.
                    $this->saveCounts($counts);

                    return false;
                }
            } while (!$finished);
        }

        $this->saveCounts($counts);

        // A restart that began during this run owns the import now.
        if ($this->generation() !== $generation) {
            return false;
        }

        if ($this->restartRequested()) {
            // A code got a holder during this pass: one more full pass,
            // which takes every request made so far.
            foreach ($this->codes->orderTypes() as $orderType) {
                $this->configs->deleteConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::CURSOR_KEY_PREFIX . $orderType);
            }
            $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::PASS_STARTED_KEY, EarlierCouponUseQueue::now());

            return false;
        }

        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::DONE_KEY, '1');
        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::FINISHED_KEY, (string) time());

        return true;
    }

    /**
     * Whether a code got a holder after the current pass started.
     *
     * @throws DatastoreErrorException
     */
    protected function restartRequested(): bool
    {
        $requested = $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::RESTART_REQUESTED_KEY);
        $started = $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::PASS_STARTED_KEY);

        return is_numeric($requested) && (!is_numeric($started) || (float) $requested > (float) $started);
    }

    /**
     * What the runs so far recorded, for the Tools page.
     *
     * @return array{sales: int, uses: int}
     */
    public function counts(): array
    {
        $stored = json_decode((string) $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::COUNTS_KEY, ''), true);

        return [
            'sales' => is_array($stored) && is_int($stored['sales'] ?? null) ? $stored['sales'] : 0,
            'uses' => is_array($stored) && is_int($stored['uses'] ?? null) ? $stored['uses'] : 0,
        ];
    }

    /**
     * Reads one page of an order type's sales, after the last sale read,
     * and keeps its place.
     *
     * @param array{sales: int, uses: int} $counts
     * @param int $generation The generation the run started in.
     * @return bool|null Whether the order type has no sales left, or null when a restart began, and the place was not kept.
     * @throws DatastoreErrorException
     */
    protected function page(string $orderType, array &$counts, int $generation): ?bool
    {
        $cursorKey = self::CURSOR_KEY_PREFIX . $orderType;
        $cursor = (int) $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $cursorKey, 0);

        // Each transaction holds one order of a type, so localId orders the
        // rows the same way on every read.
        $rows = Rows::of($this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
            ['column' => 'externalType', 'operator' => '=', 'value' => $orderType],
            ['column' => 'localId', 'operator' => '>', 'value' => $cursor],
        ], self::PAGE_SIZE, null, 'localId', 'ASC'), Mapping::class);

        foreach ($rows as $row) {
            $cursor = max($cursor, $row->getLocalId());
            $recorded = $this->importSale($orderType, $row);

            if ($recorded > 0) {
                $counts['sales']++;
                $counts['uses'] += $recorded;
            }
        }

        if ($this->generation() !== $generation) {
            return null;
        }

        if ($rows !== []) {
            $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, $cursorKey, (string) $cursor);
        }

        return count($rows) < self::PAGE_SIZE;
    }

    /**
     * The generation {@see EarlierCouponUseQueue::restart()} moves on.
     *
     * @throws DatastoreErrorException
     */
    protected function generation(): int
    {
        return (int) $this->configs->getConfigValue(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, EarlierCouponUseQueue::GENERATION_KEY, 0);
    }

    /**
     * Records one sale's uses. A sale whose uses can't be recorded, such as
     * an order the store can't read, is logged by its error class and
     * skipped, so one bad order never stops the rest. A database error is
     * thrown, so the batch is tried again from its last page.
     *
     * @return int How many uses were recorded for the sale now.
     * @throws DatastoreErrorException
     */
    protected function importSale(string $orderType, Mapping $row): int
    {
        try {
            $codes = $this->codes->codesForOrder($orderType, trim((string) $row->getExternalId()));

            if ($codes === []) {
                return 0;
            }

            try {
                $transaction = $this->transactions->find($row->getLocalId());
            } catch (RecordNotFoundException $e) {
                return 0;
            }

            // Uses are linked to sales only, as the live path links them.
            if (!$transaction instanceof Transaction || $transaction->isTest() || $this->renewals->isRenewal($transaction)) {
                return 0;
            }

            $opportunityId = $this->opportunities->of($transaction);
            $source = self::sourceOf($orderType);
            $recorded = 0;

            foreach ($codes as $code) {
                if ($this->recorder->recordEarlierSale($code, $source, $opportunityId, $transaction->getId(), $transaction->getCreatedDate()) !== null) {
                    $recorded++;
                }
            }

            return $recorded;
        } catch (DatastoreErrorException $e) {
            if (!$e instanceof RecordNotFoundException && !$e instanceof DuplicateEntryException) {
                // The database, not this sale. The batch is tried again.
                throw $e;
            }

            $this->skipped($orderType, $e);

            return 0;
        } catch (\Throwable $e) {
            $this->skipped($orderType, $e);

            return 0;
        }
    }

    protected function skipped(string $orderType, \Throwable $e): void
    {
        $this->logger->warning('The coupon uses of an earlier sale could not be recorded.', [
            'orderType' => $orderType,
            'error' => get_class($e),
        ]);
    }

    /**
     * @param array{sales: int, uses: int} $counts
     */
    protected function saveCounts(array $counts): void
    {
        $this->configs->setConfig(self::CONFIG_TYPE, self::CONFIG_SUBTYPE, self::COUNTS_KEY, (string) json_encode($counts + ['at' => time()]));
    }

    /**
     * The integration an order type's sales name as their source, as the
     * sale itself does: `wc` for `wc_order`, `edd` for `edd_order`. A
     * Siren Cloud binding type carries its Property after `@property:`.
     */
    public static function sourceOf(string $orderType): string
    {
        $type = explode('@property:', $orderType)[0];

        return str_ends_with($type, '_order') ? substr($type, 0, -strlen('_order')) : $type;
    }
}
