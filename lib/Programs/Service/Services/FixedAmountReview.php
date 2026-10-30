<?php

namespace Siren\Programs\Service\Services;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Utilities\Core\Services\UpgradeFindings;

/**
 * Finds fixed payouts the program editor may have saved 100 times too small,
 * and keeps them for an admin to check. It never changes an amount.
 *
 * From 3.0.0 until the fix of 2026-10-07 the editor sent a typed fixed
 * amount as it was, and Siren stores amounts in hundredths, so $10.00 was
 * saved as 10 and pays $0.10. A recipe, the API and an amount typed since
 * the fix were saved right, and nothing on a row says which wrote it. So an
 * admin decides, from a notice that names each program and what it pays.
 *
 * The rule: a fixed payout per sale, per product or per lead, in a currency
 * stored in hundredths, of at least 1 and under 100, which pays less than
 * one whole unit. A store with a real payout under one unit sees it listed
 * too, and dismisses it.
 *
 * @see \Siren\Incentives\Service\Services\FixedPayoutAuditService for the support tool that reads the same rule.
 */
class FixedAmountReview
{
    /** The notice the findings belong to. */
    public const NOTICE = 'fixed-amounts';

    /** Set once an org or site has been checked, so it is checked only once. */
    public const CHECKED_FLAG = 'fixed-amounts-checked';

    /** The incentive settings that hold a fixed payout. */
    public const KEYS = ['payoutPerTransaction', 'payoutPerProduct', 'payoutPerLead'];

    /** A payout stored below this pays less than one whole unit. */
    public const THRESHOLD = 100;

    /**
     * Siren Cloud runs the fixed editor from the evening of 2026-10-07 UTC,
     * so a program created later was typed into it.
     */
    public const CLOUD_CREATED_BEFORE = '2026-10-08 00:00:00';

    public function __construct(
        protected ProgramDatastore $programs,
        protected IncentiveConfigDatastore $configs,
        protected CurrencyProviderService $currencies,
        protected UpgradeFindings $findings
    ) {
    }

    /**
     * The fixed payouts that look like an entry from before the fix. Reads only.
     *
     * @param DateTimeInterface|null $createdBefore Only programs created before this, or every program.
     * @return list<array{programId: int, key: string, stored: int}>
     * @throws DatastoreErrorException
     */
    public function find(?DateTimeInterface $createdBefore = null): array
    {
        try {
            /** @var Program[] $programs */
            $programs = $this->programs->andWhere([]);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        $found = [];

        foreach ($programs as $program) {
            if ($createdBefore !== null && $program->getCreatedDate() >= $createdBefore) {
                continue;
            }

            if (!$this->inHundredths($program->getUnits())) {
                continue;
            }

            foreach (self::KEYS as $key) {
                $stored = $this->storedAmount($program->getId(), $key);

                if ($stored !== null && self::looksUnderpaid($stored)) {
                    $found[] = ['programId' => $program->getId(), 'key' => $key, 'stored' => $stored];
                }
            }
        }

        return $found;
    }

    /**
     * Keeps what {@see find()} returns for the notice, once per site or org.
     *
     * @return int How many payouts were kept.
     * @throws DatastoreErrorException
     */
    public function record(?DateTimeInterface $createdBefore = null): int
    {
        if ($this->findings->hasFlag(self::CHECKED_FLAG)) {
            return 0;
        }

        $found = $this->find($createdBefore);

        foreach ($found as $payout) {
            $this->findings->record(self::NOTICE, self::keyFor($payout['programId'], $payout['key']), $payout);
        }

        $this->findings->setFlag(self::CHECKED_FLAG);

        return count($found);
    }

    /**
     * The stored amount of one fixed payout, or null when the program has none.
     */
    public function storedAmount(int $programId, string $key): ?int
    {
        $value = $this->configs->getConfig($programId, $key);

        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        return (int) $value;
    }

    public static function looksUnderpaid(int $stored): bool
    {
        return $stored >= 1 && $stored < self::THRESHOLD;
    }

    public static function keyFor(int $programId, string $key): string
    {
        return $programId . ':' . $key;
    }

    protected function inHundredths(string $units): bool
    {
        try {
            return $this->currencies->resolveCurrency($units)->getScale() === Currency::DEFAULT_SCALE;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
