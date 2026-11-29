<?php

namespace Siren\Reporting\Database\Service\Queries;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Siren\Conversions\Database\Service\Datastores\Conversion\ConversionsTable;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementsTable;
use Siren\Reporting\Core\Interfaces\CollaboratorSalesQueries;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionsTable;
use Siren\Transactions\Database\Service\Datastores\TransactionDetail\TransactionDetailsTable;

/**
 * {@see CollaboratorSalesQueries} in one SQL read over the scoped tables,
 * as {@see ProgramSummaryDatabaseQueries} reads revenue. Bound beside it in
 * the reporting database initializer.
 */
class CollaboratorSalesDatabaseQueries implements CollaboratorSalesQueries
{
    public function __construct(
        protected ScopedTables $tables,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected ConversionsTable $conversions,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected TransactionsTable $transactions,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected TransactionDetailsTable $details,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected EngagementsTable $engagements
    ) {
    }

    /** Conversions that still credit a collaborator. A rejected or expired one does not. */
    protected const COUNTED_CONVERSIONS = ['pending', 'approved', 'complete'];

    /** Sales that did not go through. Their lines are not counted. */
    protected const UNCOUNTED_SALES = ['failed', 'cancelled'];

    /** @inheritDoc */
    public function salesTotal(int $collaboratorId, string $currency, ?DateTimeInterface $since = null): int
    {
        $credited = $this->tables->from($this->conversions, ['engagementId', 'transactionId'], [
            ['column' => 'status', 'operator' => 'IN', 'value' => self::COUNTED_CONVERSIONS],
        ]);
        $engagements = $this->tables->from($this->engagements, ['id'], [
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
        ]);
        $sales = $this->tables->from($this->transactions, ['id'], [
            ['type' => 'AND', 'clauses' => [
                ['column' => 'isTest', 'operator' => '=', 'value' => 0],
                ...($since === null ? [] : [['column' => 'dateCreated', 'operator' => '>=', 'value' => $this->utc($since)]]),
            ]],
            ['type' => 'OR', 'clauses' => [
                ['column' => 'status', 'operator' => 'IS NULL', 'value' => []],
                ['column' => 'status', 'operator' => 'NOT IN', 'value' => self::UNCOUNTED_SALES],
            ]],
        ]);
        $lines = $this->tables->from($this->details, ['transactionId', 'value', 'quantity'], [
            ['column' => 'units', 'operator' => '=', 'value' => $currency],
        ]);

        // The IN keeps a sale to one count however many of the collaborator's conversions name it.
        $rows = $this->tables->rows(
            "SELECT SUM(line.value * line.quantity) AS total
            FROM $lines AS line
            WHERE line.transactionId IN (
                SELECT conversion.transactionId FROM $credited AS conversion
                INNER JOIN $engagements AS engagement ON engagement.id = conversion.engagementId
                INNER JOIN $sales AS sale ON sale.id = conversion.transactionId
            )"
        );

        return (int) ($rows[0]['total'] ?? 0);
    }

    /** Sale dates are stored in UTC. */
    protected function utc(DateTimeInterface $moment): string
    {
        return DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
