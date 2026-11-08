<?php

namespace Siren\Reporting\Service\Services;

use DateTimeImmutable;
use DateTimeZone;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Reporting\Core\Interfaces\ProgramSummaryQueries;
use Throwable;

/**
 * The dashboard's program summary for the current calendar month, compared
 * with the same days of the month before, so the first week of a month is not
 * measured against a whole month. `previous` always means those same days.
 * `previousWhole`, where it is sent, is all of last month.
 *
 * Money is shown in the organization's own currency. Each amount says
 * whether there was money in other currencies too, which it leaves out. A
 * sale line with no currency reads as the organization's.
 *
 * The caller names the sections the person may read, and only those are
 * worked out. A section whose numbers cannot be read is left out and logged,
 * so one failure does not empty the whole dashboard.
 */
class ProgramSummaryService
{
    /** Sales, conversions and the top collaborators. Needs conversions. */
    public const SALES = 'sales';

    /** Rewards owed and held, and what was earned. Needs rewards. */
    public const REWARDS = 'rewards';

    /** Active collaborators and who joined. Needs collaborators. */
    public const COLLABORATORS = 'collaborators';

    /** Payouts that failed. Needs payouts. */
    public const PAYOUTS = 'payouts';

    /** Idle connections a check found broken. Needs inbound connections. */
    public const CONNECTIONS = 'connections';

    /** How many collaborators the top list holds. */
    public const TOP_COLLABORATORS = 5;

    /** Conversion types that count as sales. Leads are counted apart. */
    protected const SALE_TYPES = ['sale', 'renewal'];

    protected const LEAD_TYPES = ['lead'];

    public function __construct(
        protected ProgramSummaryQueries $queries,
        protected CurrencyProviderService $currencies,
        protected CollaboratorDatastore $collaborators,
        protected ConnectionHealthService $connectionHealth,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param list<string> $sections The sections to work out, from the constants above.
     * @return array<string, mixed>
     */
    public function summarize(array $sections, ?DateTimeImmutable $now = null): array
    {
        // Rows are stored on the server's clock, so every window is read on it too.
        $now = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $start = $now->modify('first day of this month')->setTime(0, 0);
        $end = $start->modify('+1 month');
        $previousStart = $start->modify('-1 month');
        $previousEnd = DateRangeResolver::samePointInPreviousMonth($now);
        $currency = $this->mainCurrency();

        $months = ['current' => $start->format('Y-m'), 'previous' => $previousStart->format('Y-m')];
        $summary = ['month' => $months['current'], 'previousMonth' => $months['previous'], 'currency' => $currency];
        $hasRewards = in_array(self::REWARDS, $sections, true);

        if (in_array(self::SALES, $sections, true)) {
            $summary += $this->section('sales', fn() => $this->sales($start, $end, $previousStart, $previousEnd, $currency));
            $summary += $this->section('conversions', fn() => $this->conversions($start, $end, $previousStart, $previousEnd, $months));
        }

        if ($hasRewards) {
            $summary += $this->section('rewards', fn() => $this->rewards($start, $end, $previousStart, $previousEnd, $months, $currency));
        }

        if (in_array(self::COLLABORATORS, $sections, true)) {
            $summary += $this->section('collaborators', fn() => $this->collaboratorCounts($previousStart, $previousEnd, $months));
        }

        if (in_array(self::SALES, $sections, true) && in_array(self::COLLABORATORS, $sections, true)) {
            $summary += $this->section('topCollaborators', fn() => $this->topCollaborators($start, $end, $currency, $hasRewards));
        }

        if (in_array(self::PAYOUTS, $sections, true)) {
            $summary += $this->section('payouts', fn() => ['failed' => $this->queries->failedPayoutCount()]);
        }

        if (in_array(self::CONNECTIONS, $sections, true)) {
            $summary += $this->section('connections', fn() => ['problems' => $this->connectionHealth->problems()]);
        }

        return $summary;
    }

    /**
     * Runs one section, or leaves it out when its numbers cannot be read.
     *
     * @param callable(): mixed $read
     * @return array<string, mixed>
     */
    protected function section(string $name, callable $read): array
    {
        try {
            return [$name => $read()];
        } catch (DatastoreErrorException $e) {
            $this->logger->warning('The dashboard left out a program summary section it could not read.', [
                'section' => $name,
                'reason' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    protected function sales(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $previousStart, DateTimeImmutable $previousEnd, string $currency): array
    {
        return [
            'referred' => [
                'current' => $this->money($this->queries->referredRevenue($start, $end), $currency),
                'previous' => $this->money($this->queries->referredRevenue($previousStart, $previousEnd), $currency),
                'previousWhole' => $this->money($this->queries->referredRevenue($previousStart, $start), $currency),
            ],
            'store' => [
                'current' => $this->money($this->queries->storeRevenue($start, $end), $currency),
                'previous' => $this->money($this->queries->storeRevenue($previousStart, $previousEnd), $currency),
            ],
        ];
    }

    /**
     * @param array{current: string, previous: string} $months
     * @return array<string, array{total: int, sales: int, leads: int}>
     * @throws DatastoreErrorException
     */
    protected function conversions(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $previousStart, DateTimeImmutable $previousEnd, array $months): array
    {
        return [
            'current' => $this->conversionTally($start, $end, $months['current']),
            'previous' => $this->conversionTally($previousStart, $previousEnd, $months['previous']),
            'previousWhole' => $this->conversionTally($previousStart, $start, $months['previous']),
        ];
    }

    /**
     * @return array{total: int, sales: int, leads: int}
     * @throws DatastoreErrorException
     */
    protected function conversionTally(DateTimeImmutable $start, DateTimeImmutable $end, string $month): array
    {
        $tally = ['total' => 0, 'sales' => 0, 'leads' => 0];

        foreach ($this->queries->conversionCounts($start, $end) as $row) {
            if ($row['period'] !== $month) {
                continue;
            }

            $tally['total'] += $row['count'];

            if (in_array($row['type'], self::SALE_TYPES, true)) {
                $tally['sales'] += $row['count'];
            } elseif (in_array($row['type'], self::LEAD_TYPES, true)) {
                $tally['leads'] += $row['count'];
            }
        }

        return $tally;
    }

    /**
     * @param array{current: string, previous: string} $months
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    protected function rewards(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $previousStart, DateTimeImmutable $previousEnd, array $months, string $currency): array
    {
        $held = $this->queries->heldRewards();

        return [
            'owed' => $this->money($this->queries->owedRewards(), $currency),
            'held' => $this->money($held['totals'], $currency),
            'heldCount' => $held['count'],
            'earned' => [
                'current' => $this->money($this->earnedTotals($start, $end, $months['current']), $currency),
                'previous' => $this->money($this->earnedTotals($previousStart, $previousEnd, $months['previous']), $currency),
                'previousWhole' => $this->money($this->earnedTotals($previousStart, $start, $months['previous']), $currency),
            ],
        ];
    }

    /**
     * @return array<string, int> The total by currency code.
     * @throws DatastoreErrorException
     */
    protected function earnedTotals(DateTimeImmutable $start, DateTimeImmutable $end, string $month): array
    {
        $totals = [];

        foreach ($this->queries->earnedRewards($start, $end) as $row) {
            if ($row['period'] === $month) {
                $totals[$row['currency']] = ($totals[$row['currency']] ?? 0) + $row['total'];
            }
        }

        return $totals;
    }

    /**
     * @param array{current: string, previous: string} $months
     * @return array{active: int, joined: array{current: int, previous: int}}
     * @throws DatastoreErrorException
     */
    protected function collaboratorCounts(DateTimeImmutable $previousStart, DateTimeImmutable $previousEnd, array $months): array
    {
        $byMonth = $this->queries->activeCollaboratorsByJoinMonth();

        return [
            'active' => array_sum($byMonth),
            'joined' => [
                'current' => $byMonth[$months['current']] ?? 0,
                'previous' => $this->queries->activeCollaboratorsJoined($previousStart, $previousEnd),
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function topCollaborators(DateTimeImmutable $start, DateTimeImmutable $end, string $currency, bool $withEarnings): array
    {
        $top = $this->queries->topCollaborators($start, $end, $currency, self::TOP_COLLABORATORS);
        $ids = array_map(fn(array $row): int => $row['collaboratorId'], $top);

        if ($ids === []) {
            return [];
        }

        $earnings = $withEarnings ? $this->queries->earningsOf($ids, $start, $end) : [];
        $names = $this->names($ids);

        return array_map(function (array $row) use ($earnings, $names, $currency, $withEarnings): array {
            $id = $row['collaboratorId'];

            return [
                'id' => $id,
                'name' => $names[$id] ?? '',
                'conversions' => $row['conversions'],
                'revenue' => ['amount' => $row['revenue'], 'otherCurrencies' => $row['otherCurrencies']],
                'earnings' => $withEarnings ? $this->money($earnings[$id] ?? [], $currency) : null,
            ];
        }, $top);
    }

    /**
     * The name to show for each collaborator, read through the scoped
     * datastore. One that cannot be read gets no name.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    protected function names(array $ids): array
    {
        try {
            $collaborators = $this->collaborators->findMultiple($ids);
        } catch (Throwable $e) {
            return [];
        }

        $names = [];

        foreach ($collaborators as $collaborator) {
            if (!$collaborator instanceof Collaborator) {
                continue;
            }

            $name = trim((string) $collaborator->getFullName());
            $names[$collaborator->getId()] = $name !== '' ? $name : trim((string) ($collaborator->getNickname() ?: $collaborator->getEmail()));
        }

        return $names;
    }

    /**
     * An amount in the organization's currency, and whether other currencies
     * held any money.
     *
     * @param array<string, int> $totals By currency code. '' is the organization's.
     * @return array{amount: int, otherCurrencies: bool}
     */
    protected function money(array $totals, string $currency): array
    {
        $amount = 0;
        $others = false;

        foreach ($totals as $code => $total) {
            if ((string) $code === '' || (string) $code === $currency) {
                $amount += $total;
            } elseif ($total !== 0) {
                $others = true;
            }
        }

        return ['amount' => $amount, 'otherCurrencies' => $others];
    }

    protected function mainCurrency(): string
    {
        try {
            $currency = $this->currencies->getDefaultCurrency();
        } catch (Throwable $e) {
            $currency = null;
        }

        return $currency?->getId() ?? 'USD';
    }
}
