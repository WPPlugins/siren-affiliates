<?php

namespace Siren\Reporting\Database\Service\Queries;

use DateTimeInterface;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorsTable;
use Siren\Conversions\Database\Service\Datastores\Conversion\ConversionsTable;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementsTable;
use Siren\Fulfillments\Database\Service\Datastores\Payout\PayoutsTable;
use Siren\Obligations\Core\Enums\ObligationHoldReasons;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;
use Siren\Reporting\Core\Interfaces\ProgramSummaryQueries;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionsTable;
use Siren\Transactions\Database\Service\Datastores\TransactionDetail\TransactionDetailsTable;

/**
 * The program summary's sums and counts, each one SQL query over subqueries
 * that {@see ScopedTables} keeps to the current organization.
 *
 * A sale's revenue is the sum of its lines, each line's value times its
 * quantity, which is how {@see \Siren\Transactions\Core\Services\TransactionTotalService}
 * totals one. Refund lines count against it.
 */
class ProgramSummaryDatabaseQueries implements ProgramSummaryQueries
{
    /**
     * Conversions that still credit someone. A rejected or expired one does not.
     *
     * An approved conversion is stored as `complete`, see
     * {@see \Siren\Conversions\Core\Services\ConversionApproveService::APPROVED}.
     * `approved` only reaches the table when `POST /conversions` is sent that status.
     */
    protected const COUNTED_CONVERSIONS = ['pending', 'approved', 'complete'];

    /** Sales that did not go through. Their revenue is not counted. */
    protected const UNCOUNTED_SALES = ['failed', 'cancelled'];

    /** Rewards that count as earned. */
    protected const EARNED_REWARDS = [ObligationStatuses::Draft, ObligationStatuses::Approved, ObligationStatuses::Complete];

    public function __construct(
        protected ScopedTables $tables,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected ConversionsTable $conversions,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected TransactionsTable $transactions,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected TransactionDetailsTable $details,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected EngagementsTable $engagements,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected ObligationsTable $obligations,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected CollaboratorsTable $collaborators,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected PayoutsTable $payouts
    ) {
    }

    /** @inheritDoc */
    public function referredRevenue(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $credited = $this->creditedConversions(['transactionId'], $start, $end);
        $sales = $this->countedSales(['id']);
        $lines = $this->lines();

        return $this->totalsByCurrency($this->tables->rows(
            "SELECT line.units AS currency, SUM(line.value * line.quantity) AS total
            FROM $lines AS line
            WHERE line.transactionId IN (
                SELECT conversion.transactionId FROM $credited AS conversion
                INNER JOIN $sales AS sale ON sale.id = conversion.transactionId
            )
            GROUP BY line.units"
        ));
    }

    /** @inheritDoc */
    public function storeRevenue(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $sales = $this->countedSales(['id'], $this->window($start, $end));
        $lines = $this->lines();

        return $this->totalsByCurrency($this->tables->rows(
            "SELECT line.units AS currency, SUM(line.value * line.quantity) AS total
            FROM $lines AS line
            INNER JOIN $sales AS sale ON sale.id = line.transactionId
            GROUP BY line.units"
        ));
    }

    /** @inheritDoc */
    public function conversionCounts(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $credited = $this->creditedConversions(['id', 'type', 'transactionId', 'dateCreated'], $start, $end);
        $tests = $this->testSales();

        $rows = $this->tables->rows(
            "SELECT DATE_FORMAT(conversion.dateCreated, '%Y-%m') AS period, conversion.type AS type, COUNT(*) AS total
            FROM $credited AS conversion
            WHERE conversion.transactionId IS NULL OR conversion.transactionId NOT IN (SELECT test.id FROM $tests AS test)
            GROUP BY period, conversion.type"
        );

        return array_map(fn(array $row): array => [
            'period' => (string) $row['period'],
            'type' => (string) $row['type'],
            'count' => (int) $row['total'],
        ], $rows);
    }

    /** @inheritDoc */
    public function owedRewards(): array
    {
        $owed = $this->rewards(['awardType', 'value'], [
            ['column' => 'status', 'operator' => '=', 'value' => ObligationStatuses::Approved],
        ]);

        return $this->totalsByCurrency($this->tables->rows(
            "SELECT reward.awardType AS currency, SUM(reward.value) AS total FROM $owed AS reward GROUP BY reward.awardType"
        ));
    }

    /** @inheritDoc */
    public function heldRewards(): array
    {
        $held = $this->tables->from($this->obligations, ['awardType', 'value'], [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'status', 'operator' => '=', 'value' => ObligationStatuses::Draft],
                ['column' => 'holdReason', 'operator' => 'IS NOT NULL', 'value' => []],
                ['column' => 'holdReason', 'operator' => '!=', 'value' => ObligationHoldReasons::TestSale],
            ]],
        ]);

        $rows = $this->tables->rows(
            "SELECT reward.awardType AS currency, SUM(reward.value) AS total, COUNT(*) AS held FROM $held AS reward GROUP BY reward.awardType"
        );

        return [
            'totals' => $this->totalsByCurrency($rows),
            'count' => array_sum(array_map(fn(array $row): int => (int) $row['held'], $rows)),
        ];
    }

    /** @inheritDoc */
    public function earnedRewards(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $earned = $this->earned(['awardType', 'value', 'dateCreated'], $start, $end);

        $rows = $this->tables->rows(
            "SELECT DATE_FORMAT(reward.dateCreated, '%Y-%m') AS period, reward.awardType AS currency, SUM(reward.value) AS total
            FROM $earned AS reward
            GROUP BY period, reward.awardType"
        );

        return array_map(fn(array $row): array => [
            'period' => (string) $row['period'],
            'currency' => (string) $row['currency'],
            'total' => (int) $row['total'],
        ], $rows);
    }

    /** @inheritDoc */
    public function activeCollaboratorsByJoinMonth(): array
    {
        $active = $this->tables->from($this->collaborators, ['dateCreated'], [
            ['column' => 'status', 'operator' => '=', 'value' => 'active'],
        ]);

        $counts = [];

        foreach ($this->tables->rows(
            "SELECT DATE_FORMAT(collaborator.dateCreated, '%Y-%m') AS period, COUNT(*) AS total FROM $active AS collaborator GROUP BY period"
        ) as $row) {
            $counts[(string) $row['period']] = (int) $row['total'];
        }

        return $counts;
    }

    /** @inheritDoc */
    public function activeCollaboratorsJoined(DateTimeInterface $start, DateTimeInterface $end): int
    {
        $joined = $this->tables->from($this->collaborators, ['id'], [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'status', 'operator' => '=', 'value' => 'active'],
                ...$this->window($start, $end),
            ]],
        ]);

        $rows = $this->tables->rows("SELECT COUNT(*) AS total FROM $joined AS collaborator");

        return (int) ($rows[0]['total'] ?? 0);
    }

    /** @inheritDoc */
    public function topCollaborators(DateTimeInterface $start, DateTimeInterface $end, string $currency, int $limit): array
    {
        $credited = $this->creditedConversions(['id', 'engagementId', 'transactionId'], $start, $end);
        $engagements = $this->tables->from($this->engagements, ['id', 'collaboratorId']);
        $tests = $this->testSales();
        $sales = $this->countedSales(['id']);
        $lines = $this->lines();
        // The line table's own alias, so the condition below reads its columns.
        $line = $this->details->getAlias();
        $inCurrency = $this->tables->condition($this->details, 'units', 'IN', $currency, '');
        $limit = max(1, $limit);

        // Each collaborator's conversions, then the revenue of the distinct
        // sales those conversions credit, so a sale credited twice to one
        // collaborator counts once for them.
        $rows = $this->tables->rows(
            "SELECT credit.collaboratorId AS collaboratorId, credit.conversions AS conversions,
                COALESCE(sold.total, 0) AS revenue, COALESCE(sold.others, 0) AS others
            FROM (
                SELECT engagement.collaboratorId AS collaboratorId, COUNT(*) AS conversions
                FROM $credited AS conversion
                INNER JOIN $engagements AS engagement ON engagement.id = conversion.engagementId
                WHERE conversion.transactionId IS NULL OR conversion.transactionId NOT IN (SELECT test.id FROM $tests AS test)
                GROUP BY engagement.collaboratorId
            ) AS credit
            LEFT JOIN (
                SELECT pair.collaboratorId AS collaboratorId,
                    SUM(CASE WHEN $inCurrency THEN $line.value * $line.quantity ELSE 0 END) AS total,
                    SUM(CASE WHEN $inCurrency THEN 0 ELSE 1 END) AS others
                FROM (
                    SELECT DISTINCT engagement.collaboratorId AS collaboratorId, conversion.transactionId AS transactionId
                    FROM $credited AS conversion
                    INNER JOIN $engagements AS engagement ON engagement.id = conversion.engagementId
                    INNER JOIN $sales AS sale ON sale.id = conversion.transactionId
                ) AS pair
                INNER JOIN $lines AS $line ON $line.transactionId = pair.transactionId
                GROUP BY pair.collaboratorId
            ) AS sold ON sold.collaboratorId = credit.collaboratorId
            ORDER BY revenue DESC, conversions DESC, collaboratorId ASC
            LIMIT $limit"
        );

        return array_map(fn(array $row): array => [
            'collaboratorId' => (int) $row['collaboratorId'],
            'conversions' => (int) $row['conversions'],
            'revenue' => (int) $row['revenue'],
            'otherCurrencies' => (int) $row['others'] > 0,
        ], $rows);
    }

    /** @inheritDoc */
    public function earningsOf(array $collaboratorIds, DateTimeInterface $start, DateTimeInterface $end): array
    {
        if ($collaboratorIds === []) {
            return [];
        }

        $earned = $this->earned(['collaboratorId', 'awardType', 'value'], $start, $end, [
            ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => array_map('intval', $collaboratorIds)],
        ]);

        $earnings = [];

        foreach ($this->tables->rows(
            "SELECT reward.collaboratorId AS collaboratorId, reward.awardType AS currency, SUM(reward.value) AS total
            FROM $earned AS reward
            GROUP BY reward.collaboratorId, reward.awardType"
        ) as $row) {
            $earnings[(int) $row['collaboratorId']][(string) $row['currency']] = (int) $row['total'];
        }

        return $earnings;
    }

    /** @inheritDoc */
    public function failedPayoutCount(): int
    {
        $failed = $this->tables->from($this->payouts, ['id'], [
            ['column' => 'status', 'operator' => '=', 'value' => 'failed'],
        ]);

        $rows = $this->tables->rows("SELECT COUNT(*) AS total FROM $failed AS payout");

        return (int) ($rows[0]['total'] ?? 0);
    }

    /**
     * Conversions made in the window that still credit someone.
     *
     * @param list<string> $columns
     */
    protected function creditedConversions(array $columns, DateTimeInterface $start, DateTimeInterface $end): string
    {
        return $this->tables->from($this->conversions, $columns, [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'status', 'operator' => 'IN', 'value' => self::COUNTED_CONVERSIONS],
                ...$this->window($start, $end),
            ]],
        ]);
    }

    /**
     * Real sales that went through, optionally narrowed further.
     *
     * A sale recorded before sales had a status has none, and counts.
     *
     * @param list<string> $columns
     * @param list<array<string, mixed>> $clauses
     */
    protected function countedSales(array $columns, array $clauses = []): string
    {
        return $this->tables->from($this->transactions, $columns, [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'isTest', 'operator' => '=', 'value' => 0],
                ...$clauses,
            ]],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'status', 'operator' => 'IS NULL', 'value' => []],
                ['column' => 'status', 'operator' => 'NOT IN', 'value' => self::UNCOUNTED_SALES],
            ]],
        ]);
    }

    /** Sales an admin sent as a test. */
    protected function testSales(): string
    {
        return $this->tables->from($this->transactions, ['id'], [
            ['column' => 'isTest', 'operator' => '=', 'value' => 1],
        ]);
    }

    /** Every sale line the scope reads. */
    protected function lines(): string
    {
        return $this->tables->from($this->details, ['transactionId', 'value', 'quantity', 'units']);
    }

    /**
     * Rewards that are not from a test sale, with the clauses given.
     *
     * @param list<string> $columns
     * @param list<array<string, mixed>> $clauses
     */
    protected function rewards(array $columns, array $clauses): string
    {
        return $this->tables->from($this->obligations, $columns, [
            ['type' => 'AND', 'clauses' => $clauses],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'holdReason', 'operator' => 'IS NULL', 'value' => []],
                ['column' => 'holdReason', 'operator' => '!=', 'value' => ObligationHoldReasons::TestSale],
            ]],
        ]);
    }

    /**
     * Rewards made in the window that count as earned.
     *
     * @param list<string> $columns
     * @param list<array<string, mixed>> $clauses
     */
    protected function earned(array $columns, DateTimeInterface $start, DateTimeInterface $end, array $clauses = []): string
    {
        return $this->rewards($columns, [
            ['column' => 'status', 'operator' => 'IN', 'value' => self::EARNED_REWARDS],
            ...$this->window($start, $end),
            ...$clauses,
        ]);
    }

    /**
     * Clauses keeping rows to those made in the window.
     *
     * @return list<array<string, mixed>>
     */
    protected function window(DateTimeInterface $start, DateTimeInterface $end): array
    {
        return [
            ['column' => 'dateCreated', 'operator' => '>=', 'value' => $start->format('Y-m-d H:i:s')],
            ['column' => 'dateCreated', 'operator' => '<', 'value' => $end->format('Y-m-d H:i:s')],
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows Rows holding a currency and a total.
     * @return array<string, int>
     */
    protected function totalsByCurrency(array $rows): array
    {
        $totals = [];

        foreach ($rows as $row) {
            $currency = (string) ($row['currency'] ?? '');
            $totals[$currency] = ($totals[$currency] ?? 0) + (int) $row['total'];
        }

        return $totals;
    }
}
