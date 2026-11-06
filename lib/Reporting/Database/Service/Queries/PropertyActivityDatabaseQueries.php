<?php

namespace Siren\Reporting\Database\Service\Queries;

use DateTimeImmutable;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementsTable;
use Siren\Reporting\Core\Interfaces\PropertyActivity;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionsTable;

/**
 * Each store's sales and visits, read in the database.
 *
 * A sale is a transaction recorded on the store. A visit is an engagement
 * the store's tracking script recorded, such as a referred site visit.
 */
class PropertyActivityDatabaseQueries implements PropertyActivity
{
    public function __construct(
        protected ScopedTables $tables,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected TransactionsTable $transactions,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (as above) */
        protected EngagementsTable $engagements
    ) {
    }

    /** @inheritDoc */
    public function latest(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        $stores = [['column' => 'propertyId', 'operator' => 'IN', 'value' => $propertyIds]];
        $sales = $this->tables->from($this->transactions, ['propertyId', 'dateCreated'], [
            ['type' => 'AND', 'clauses' => [['column' => 'isTest', 'operator' => '=', 'value' => 0], ...$stores]],
        ]);
        $visits = $this->tables->from($this->engagements, ['propertyId', 'dateCreated'], [
            ['type' => 'AND', 'clauses' => $stores],
        ]);

        $latest = [];

        foreach ($this->tables->rows(
            "SELECT activity.propertyId AS propertyId, MAX(activity.dateCreated) AS latest
            FROM (
                SELECT sale.propertyId AS propertyId, MAX(sale.dateCreated) AS dateCreated FROM $sales AS sale GROUP BY sale.propertyId
                UNION ALL
                SELECT visit.propertyId AS propertyId, MAX(visit.dateCreated) AS dateCreated FROM $visits AS visit GROUP BY visit.propertyId
            ) AS activity
            GROUP BY activity.propertyId"
        ) as $row) {
            if ($row['latest'] !== null) {
                $latest[(int) $row['propertyId']] = new DateTimeImmutable((string) $row['latest']);
            }
        }

        return $latest;
    }

}
