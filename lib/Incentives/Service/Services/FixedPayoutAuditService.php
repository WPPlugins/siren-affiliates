<?php

namespace Siren\Incentives\Service\Services;

use DateTimeInterface;
use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Models\Currency;
use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;

/**
 * Finds fixed payouts that an older program editor may have saved at the
 * wrong size, and changes one when told to.
 *
 * Two editors got this wrong, in opposite directions:
 *
 * - Before the fix of 2026-10-07 the editor sent the typed number as it was.
 *   A $10 payout was stored as 10, which is ten cents.
 * - From that fix until currencies carried their own scale, the editor
 *   multiplied every typed number by 100. A 5 point payout was stored as 500
 *   points.
 *
 * Nothing on a row says which editor wrote it, and a recipe, the API and the
 * old WordPress editor always wrote the right number. So {@see self::audit()}
 * only reads and reports, and {@see self::repair()} changes one named program
 * by a stated factor and only when asked to apply.
 *
 * Neither touches obligations, payouts or the credit ledger. Those record
 * what was promised or paid.
 *
 * @see docs/architecture/currency-formatting.md
 */
class FixedPayoutAuditService
{
    /** Incentive settings that hold a fixed payout as a stored amount. */
    public const FIXED_PAYOUT_KEYS = ['payoutPerTransaction', 'payoutPerProduct', 'payoutPerLead'];

    /** The day the editor began multiplying every fixed payout by 100. */
    public const DEFAULT_CUTOFF = '2026-10-07';

    /** A real-money payout stored below this is under one whole unit. */
    public const DEFAULT_THRESHOLD = 100;

    public const FINDING_OK = 'ok';
    public const FINDING_TOO_LARGE = 'likely 100 times too large';
    public const FINDING_HUMAN_LOOK = 'needs a human look';

    /** Engagement ids looked up per query when counting a program's obligations. */
    protected const CHUNK = 500;

    public function __construct(
        protected ProgramDatastore $programs,
        protected IncentiveConfigDatastore $configs,
        protected CurrencyProviderService $currencies,
        protected CurrencyAmountService $amounts,
        protected EngagementDatastore $engagements,
        protected ConversionDatastore $conversions,
        protected ObligationDatastore $obligations
    ) {
    }

    /**
     * Lists every fixed payout in the current org with what its stored value
     * means. Reads only.
     *
     * @param DateTimeInterface $cutoff The day the editor began multiplying by 100.
     * @param int $threshold A real-money payout stored below this needs a human look.
     * @return array<int, array{
     *     programId: int, name: string, status: string, units: string, scale: int, lastSaved: string,
     *     key: string, stored: int, readsAs: string, inHundredths: string, finding: string,
     *     suggestion: ?string, obligations: array<string, array{count: int, total: int}>
     * }>
     * @throws DatastoreErrorException
     */
    public function audit(DateTimeInterface $cutoff, int $threshold = self::DEFAULT_THRESHOLD): array
    {
        $rows = [];

        /** @var Program $program */
        foreach ($this->programs->andWhere([]) as $program) {
            $currency = $this->currencyFor($program->getUnits());
            $modified = $program->getModifiedDate();

            foreach (self::FIXED_PAYOUT_KEYS as $key) {
                $value = $this->configs->getConfig($program->getId(), $key);

                if ($value === null || $value === '' || !is_numeric($value)) {
                    continue;
                }

                $stored = (int) $value;
                $finding = $this->classify($stored, $currency, $modified, $cutoff, $threshold);

                $rows[] = [
                    'programId' => $program->getId(),
                    'name' => (string) $program->getName(),
                    'status' => (string) $program->getStatus(),
                    'units' => $program->getUnits(),
                    'scale' => $currency->getScale(),
                    'lastSaved' => $modified->format('Y-m-d H:i'),
                    'key' => $key,
                    'stored' => $stored,
                    // What the value means now, through the currency's own scale.
                    'readsAs' => $this->amounts->format($stored, $currency),
                    // What the same integer means read in hundredths, the one
                    // rule every screen applied before currencies had a scale.
                    'inHundredths' => $this->amounts->format($stored, $this->inHundredths($currency)),
                    'finding' => $finding,
                    'suggestion' => $this->suggest($finding, $stored, $currency),
                    'obligations' => $finding === self::FINDING_OK ? [] : $this->obligationsThrough($program->getId()),
                ];
            }
        }

        return $rows;
    }

    /**
     * Changes one program's fixed payout by a factor, or reports what would change.
     *
     * @param int $programId The program to change.
     * @param string $operation 'divide' or 'multiply'.
     * @param int $factor A whole number above 1.
     * @param bool $apply False reports the change and writes nothing.
     * @return array<int, array{key: string, before: int, after: int, beforeReadsAs: string, afterReadsAs: string, applied: bool}>
     * @throws InvalidArgumentException When the request cannot be carried out exactly.
     * @throws RecordNotFoundException When the program does not exist in this org.
     * @throws DatastoreErrorException
     */
    public function repair(int $programId, string $operation, int $factor, bool $apply): array
    {
        if (!in_array($operation, ['divide', 'multiply'], true)) {
            throw new InvalidArgumentException('The operation must be divide or multiply.');
        }

        if ($factor < 2) {
            throw new InvalidArgumentException('The factor must be a whole number above 1.');
        }

        /** @var Program $program */
        $program = $this->programs->find($programId);
        $currency = $this->currencyFor($program->getUnits());
        $changes = [];

        foreach (self::FIXED_PAYOUT_KEYS as $key) {
            $value = $this->configs->getConfig($programId, $key);

            if ($value === null || $value === '' || !is_numeric($value)) {
                continue;
            }

            $before = (int) $value;

            if ($operation === 'divide' && $before % $factor !== 0) {
                throw new InvalidArgumentException(
                    \esc_html("{$key} is {$before}, which does not divide by {$factor} exactly. Nothing was changed."
                ));
            }

            $after = $operation === 'divide' ? intdiv($before, $factor) : $before * $factor;

            if ($after > $this->amounts->maxStored($currency)) {
                throw new InvalidArgumentException(\esc_html("{$key} would become {$after}, which is above the largest amount allowed. Nothing was changed."));
            }

            $changes[] = [
                'key' => $key,
                'before' => $before,
                'after' => $after,
                'beforeReadsAs' => $this->amounts->format($before, $currency),
                'afterReadsAs' => $this->amounts->format($after, $currency),
                'applied' => false,
            ];
        }

        if (!$apply) {
            return $changes;
        }

        foreach ($changes as $index => $change) {
            $this->configs->setConfig($programId, $change['key'], $change['after']);
            $changes[$index]['applied'] = true;
        }

        return $changes;
    }

    /**
     * The definition for a program's currency, for the org the command is
     * working on. The registry resolves an org's own currencies from that
     * org's rows on every call, so walking every org in one process is safe.
     */
    protected function currencyFor(string $units): Currency
    {
        return $this->currencies->resolveCurrency($units);
    }

    /**
     * The same currency read in hundredths.
     */
    protected function inHundredths(Currency $currency): Currency
    {
        return new Currency(
            $currency->getId(),
            $currency->getSymbol(),
            $currency->getPosition(),
            $currency->getName(),
            Currency::DEFAULT_SCALE,
            $currency->getScale() === Currency::DEFAULT_SCALE ? $currency->getDecimalPlaces() : Currency::DEFAULT_SCALE,
            $currency->getType()
        );
    }

    protected function classify(int $stored, Currency $currency, DateTimeInterface $modified, DateTimeInterface $cutoff, int $threshold): string
    {
        if ($stored <= 0) {
            return self::FINDING_OK;
        }

        $savedSinceCutoff = $modified >= $cutoff;

        // Whole-unit currency, a multiple of 100, saved while the editor multiplied by 100.
        if ($currency->getScale() === 0 && $stored % 100 === 0 && $savedSinceCutoff) {
            return self::FINDING_TOO_LARGE;
        }

        // Real money under one whole unit, saved while the editor sent the typed number as it was.
        if ($currency->getScale() === Currency::DEFAULT_SCALE && $stored < $threshold && !$savedSinceCutoff) {
            return self::FINDING_HUMAN_LOOK;
        }

        return self::FINDING_OK;
    }

    protected function suggest(string $finding, int $stored, Currency $currency): ?string
    {
        if ($finding === self::FINDING_TOO_LARGE) {
            return 'If ' . $this->amounts->format(intdiv($stored, 100), $currency) . ' was meant, repair with --divide=100.';
        }

        if ($finding === self::FINDING_HUMAN_LOOK) {
            return 'If ' . $this->amounts->format($stored * 100, $currency) . ' was meant, repair with --multiply=100.';
        }

        return null;
    }

    /**
     * Counts and sums the obligations issued through a program, by status.
     *
     * An obligation holds no program id. The path is program, engagement,
     * conversion, obligation.
     *
     * @return array<string, array{count: int, total: int}>
     * @throws DatastoreErrorException
     */
    protected function obligationsThrough(int $programId): array
    {
        $engagementIds = [];

        /** @var Engagement $engagement */
        foreach ($this->engagements->andWhere([['column' => 'programId', 'operator' => '=', 'value' => $programId]]) as $engagement) {
            $engagementIds[] = $engagement->getId();
        }

        $summary = [];

        foreach (array_chunk($engagementIds, self::CHUNK) as $chunk) {
            $obligationIds = [];

            /** @var Conversion $conversion */
            foreach ($this->conversions->andWhere([['column' => 'engagementId', 'operator' => 'IN', 'value' => $chunk]]) as $conversion) {
                if ($conversion->getObligationId() !== null) {
                    $obligationIds[] = $conversion->getObligationId();
                }
            }

            if ($obligationIds === []) {
                continue;
            }

            /** @var Obligation $obligation */
            foreach ($this->obligations->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => array_values(array_unique($obligationIds))]]) as $obligation) {
                $status = $obligation->getStatus();
                $summary[$status] = $summary[$status] ?? ['count' => 0, 'total' => 0];
                $summary[$status]['count']++;
                $summary[$status]['total'] += $obligation->getValue();
            }
        }

        ksort($summary);

        return $summary;
    }
}
