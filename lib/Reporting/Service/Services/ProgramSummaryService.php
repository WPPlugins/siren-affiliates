<?php

namespace Siren\Reporting\Service\Services;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Reporting\Core\Interfaces\ProgramSummaryQueries;
use Throwable;

/**
 * The dashboard's program summary for the current calendar month, compared
 * with the month before.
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
        $now ??= new DateTimeImmutable();
        $start = $now->modify('first day of this month')->setTime(0, 0);
        $end = $start->modify('+1 month');
        $previousStart = $start->modify('-1 month');
        $currency = $this->mainCurrency();

        $months = ['current' => $start->format('Y-m'), 'previous' => $previousStart->format('Y-m')];
        $summary = ['month' => $months['current'], 'previousMonth' => $months['previous'], 'currency' => $currency];
        $hasRewards = in_array(self::REWARDS, $sections, true);

        if (in_array(self::SALES, $sections, true)) {
            $summary += $this->section('sales', fn() => $this->sales($start, $end, $previousStart, $currency));
            $summary += $this->section('conversions', fn() => $this->conversions($previousStart, $end, $months));
        }

        if ($hasRewards) {
            $summary += $this->section('rewards', fn() => $this->rewards($previousStart, $end, $months, $currency));
        }

        if (in_array(self::COLLABORATORS, $sections, true)) {
            $summary += $this->section('collaborators', fn() => $this->collaboratorCounts($months));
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
    protected function sales(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $previousStart, string $currency): array
    {
        return [
            'referred' => [
                'current' => $this->money($this->queries->referredRevenue($start, $end), $currency),
                'previous' => $this->money($this->queries->referredRevenue($previousStart, $start), $currency),
            ],
            'store' => [
                'current' => $this->money($this->queries->storeRevenue($start, $end), $currency),
                'previous' => $this->money($this->queries->storeRevenue($previousStart, $start), $currency),
            ],
        ];
    }

    /**
     * @param array{current: string, previous: string} $months
     * @return array<string, array{total: int, sales: int, leads: int}>
     * @throws DatastoreErrorException
     */
    protected function conversions(DateTimeImmutable $previousStart, DateTimeImmutable $end, array $months): array
    {
        $counts = [];

        foreach ($months as $key => $month) {
            $counts[$key] = ['total' => 0, 'sales' => 0, 'leads' => 0];
        }

        foreach ($this->queries->conversionCounts($previousStart, $end) as $row) {
            $key = array_search($row['period'], $months, true);

            if ($key === false) {
                continue;
            }

            $counts[$key]['total'] += $row['count'];

            if (in_array($row['type'], self::SALE_TYPES, true)) {
                $counts[$key]['sales'] += $row['count'];
            } elseif (in_array($row['type'], self::LEAD_TYPES, true)) {
                $counts[$key]['leads'] += $row['count'];
            }
        }

        return $counts;
    }

    /**
     * @param array{current: string, previous: string} $months
     * @return array<string, mixed>
     * @throws DatastoreErrorException
     */
    protected function rewards(DateTimeImmutable $previousStart, DateTimeImmutable $end, array $months, string $currency): array
    {
        $held = $this->queries->heldRewards();
        $earned = ['current' => [], 'previous' => []];

        foreach ($this->queries->earnedRewards($previousStart, $end) as $row) {
            $key = array_search($row['period'], $months, true);

            if ($key !== false) {
                $earned[$key][$row['currency']] = ($earned[$key][$row['currency']] ?? 0) + $row['total'];
            }
        }

        return [
            'owed' => $this->money($this->queries->owedRewards(), $currency),
            'held' => $this->money($held['totals'], $currency),
            'heldCount' => $held['count'],
            'earned' => [
                'current' => $this->money($earned['current'], $currency),
                'previous' => $this->money($earned['previous'], $currency),
            ],
        ];
    }

    /**
     * @param array{current: string, previous: string} $months
     * @return array{active: int, joined: array{current: int, previous: int}}
     * @throws DatastoreErrorException
     */
    protected function collaboratorCounts(array $months): array
    {
        $byMonth = $this->queries->activeCollaboratorsByJoinMonth();

        return [
            'active' => array_sum($byMonth),
            'joined' => [
                'current' => $byMonth[$months['current']] ?? 0,
                'previous' => $byMonth[$months['previous']] ?? 0,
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
