<?php

namespace Siren\Coupons\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskDispatchFailedException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Core\Interfaces\DelayedTaskStrategy;
use Siren\Coupons\Core\Interfaces\SaleCouponCodes;
use Siren\Coupons\Core\Tasks\ImportEarlierSaleCouponUses;

/**
 * Queues {@see ImportEarlierSaleCouponUses}, the import of earlier sales'
 * coupon uses, and keeps one run waiting at a time.
 *
 * - {@see queue()} queues the next run, unless one is already waiting.
 * - {@see restart()} asks for every sale to be read again, for a code that
 *   just got a holder, or once the store's existing coupons were read.
 *   Requests coalesce into one more full pass. Uses already recorded stay, so
 *   it only adds what is missing.
 * - {@see resumeIfStalled()} queues a run when the import isn't done and
 *   nothing has run or waited for a while, such as after a lost task, and
 *   starts a pass for a request a finished import never took, or for an
 *   import that finished under an older rule.
 *
 * Each run is its own task round, so the done mark the task strategy keeps
 * for one round never drops the next.
 */
class EarlierCouponUseQueue
{
    public const PENDING_KEY = 'pending';
    public const LAST_RUN_KEY = 'lastRunAt';
    public const ROUND_KEY = 'round';
    public const GENERATION_KEY = 'generation';
    public const RESTART_REQUESTED_KEY = 'restartRequestedAt';
    public const PASS_STARTED_KEY = 'passStartedAt';
    public const FINISHED_KEY = 'finishedAt';
    public const RULES_KEY = 'rulesVersion';

    /**
     * Which codes the import counts. Raise it when that changes, so an
     * import that already finished reads every sale once more. 2 counts
     * coupons no collaborator holds.
     */
    public const RULES_VERSION = '2';

    /** How long after its due time a waiting run still counts as waiting. */
    public const PENDING_GRACE_SECONDS = 1800;

    /** How long without a run before the import counts as stalled. */
    public const STALLED_SECONDS = 7200;

    public function __construct(
        protected ConfigDatastore $configs,
        protected DelayedTaskStrategy $delayed,
        protected SaleCouponCodes $codes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Queues the next run after the delay, unless a run is already waiting.
     *
     * @throws DatastoreErrorException
     */
    public function queue(int $delaySeconds = 0): void
    {
        $now = time();
        $pending = $this->number(self::PENDING_KEY);

        if ($pending !== null && $pending + self::PENDING_GRACE_SECONDS > $now) {
            return;
        }

        $round = ($this->number(self::ROUND_KEY) ?? 0) + 1;
        $this->set(self::ROUND_KEY, (string) $round);
        $this->set(self::PENDING_KEY, (string) ($now + $delaySeconds));

        try {
            $this->delayed->dispatchAfter(new ImportEarlierSaleCouponUses($round), $delaySeconds);
        } catch (TaskDispatchFailedException $e) {
            $this->configs->deleteConfig(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, self::PENDING_KEY);
            $this->logger->logException($e, 'The coupon uses of earlier sales could not be queued.');
        }
    }

    /**
     * Marks a run as started: nothing waits now, and the import is alive.
     *
     * @throws DatastoreErrorException
     */
    public function started(): void
    {
        $this->configs->deleteConfig(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, self::PENDING_KEY);
        $this->set(self::LAST_RUN_KEY, (string) time());
    }

    /**
     * Asks for every earlier sale to be read again, for a code that just got
     * a holder, or once the store's existing coupons were read. Requests
     * coalesce:
     *
     * - The request is always noted first.
     * - While a pass runs, including the first import, that is all. When the
     *   pass ends, it sees the request and runs exactly one more full pass.
     *   A request during that pass is noted again.
     * - While the import is idle, one new full pass starts now.
     *
     * Where no store can be read, as on Siren Cloud, it does nothing.
     *
     * @throws DatastoreErrorException
     */
    public function restart(): void
    {
        $orderTypes = $this->codes->orderTypes();

        if ($orderTypes === []) {
            return;
        }

        $this->set(self::RESTART_REQUESTED_KEY, self::now());

        if (!$this->isIdle()) {
            return;
        }

        $this->startPass($orderTypes);
    }

    /**
     * Whether the import finished and no pass runs.
     *
     * @throws DatastoreErrorException
     */
    protected function isIdle(): bool
    {
        return $this->configs->getConfigValue(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, self::FINISHED_KEY) !== null
            && $this->configs->getConfigValue(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, SaleCouponUseImport::DONE_KEY) === '1';
    }

    /**
     * Whether a request is newer than the start of the last pass.
     *
     * @throws DatastoreErrorException
     */
    protected function requestWaits(): bool
    {
        $requested = $this->configs->getConfigValue(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, self::RESTART_REQUESTED_KEY);
        $started = $this->configs->getConfigValue(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, self::PASS_STARTED_KEY);

        return is_numeric($requested) && (!is_numeric($started) || (float) $requested > (float) $started);
    }

    /**
     * Whether the last pass counted codes by an older rule.
     *
     * @throws DatastoreErrorException
     */
    protected function underOlderRule(): bool
    {
        return $this->configs->getConfigValue(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, self::RULES_KEY) !== self::RULES_VERSION;
    }

    /**
     * Starts a full pass from the first sale. A run still finishing its last
     * page sees the new generation and keeps nothing it read.
     *
     * @param list<string> $orderTypes
     * @throws DatastoreErrorException
     */
    protected function startPass(array $orderTypes): void
    {
        $this->set(self::GENERATION_KEY, (string) (($this->number(self::GENERATION_KEY) ?? 0) + 1));
        $this->configs->deleteConfig(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, SaleCouponUseImport::DONE_KEY);

        foreach ($orderTypes as $orderType) {
            $this->configs->deleteConfig(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, SaleCouponUseImport::CURSOR_KEY_PREFIX . $orderType);
        }

        $this->set(self::PASS_STARTED_KEY, self::now());
        $this->queue();
    }

    /**
     * The current time, to the microsecond, as text that sorts and compares
     * as a number.
     */
    public static function now(): string
    {
        return sprintf('%.6F', microtime(true));
    }

    /**
     * Queues a run when the import isn't done, no run waits, and none ran
     * for {@see STALLED_SECONDS}. When the import is done but a request is
     * newer than its last pass, such as one a run lost as it finished, or the
     * pass ran under an older rule, it starts that pass.
     *
     * @throws DatastoreErrorException
     */
    public function resumeIfStalled(): void
    {
        if ($this->configs->getConfigValue(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, SaleCouponUseImport::DONE_KEY) === '1') {
            $orderTypes = $this->codes->orderTypes();

            if ($orderTypes !== [] && ($this->requestWaits() || $this->underOlderRule())) {
                $this->startPass($orderTypes);
            }

            return;
        }

        $lastRun = $this->number(self::LAST_RUN_KEY);

        if ($lastRun !== null && $lastRun + self::STALLED_SECONDS > time()) {
            return;
        }

        $this->queue();
    }

    /** The current generation, which {@see restart()} moves on. */
    public function generation(): int
    {
        return $this->number(self::GENERATION_KEY) ?? 0;
    }

    protected function number(string $key): ?int
    {
        $value = $this->configs->getConfigValue(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, $key);

        return is_numeric($value) ? (int) $value : null;
    }

    protected function set(string $key, string $value): void
    {
        $this->configs->setConfig(SaleCouponUseImport::CONFIG_TYPE, SaleCouponUseImport::CONFIG_SUBTYPE, $key, $value);
    }
}
