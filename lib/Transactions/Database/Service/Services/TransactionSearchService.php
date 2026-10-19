<?php

namespace Siren\Transactions\Database\Service\Services;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Database\ClauseBuilder;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionsTable;
use Siren\Transactions\Database\Service\Datastores\TransactionDetail\TransactionDetailsTable;

class TransactionSearchService
{
    public function __construct(
        protected QueryBuilder $queryBuilder,
        protected TransactionDetailsTable $detailsTable,
        protected TransactionsTable $transactionsTable,
        protected ClauseBuilder $clauseBuilder,
        protected QueryStrategy $queryStrategy,
        protected TransactionDatastore $transactions
    )
    {
    }

    protected function buildSearchClause(string $term): ClauseBuilder
    {
        return $this->clauseBuilder
            ->reset()
            ->useTable($this->detailsTable)
            ->where('name', 'LIKE', '%' . $term . '%')
            ->orWhere('description', 'LIKE', '%' . $term . '%');
    }

    /**
     * Searches transaction details by name and description, returning an array of transaction IDs that match the search term.
     *
     * @param string $term The search term to match against transaction detail names and descriptions.
     * @param int $limit Maximum number of transaction IDs to return.
     * @param int $offset Number of results to skip for pagination.
     * @return int[] Array of transaction IDs matching the search criteria, or an empty array if none found or if an error occurs.
     */
    public function getFoundTransactionIds(string $term, int $limit, int $offset)
    {
        $query = $this->queryBuilder->reset()->useTable($this->detailsTable)->select('transactionId')
            ->rightJoin($this->transactionsTable, 'transactionId', 'id')
            ->from($this->detailsTable)
            ->where($this->buildSearchClause($term))
            ->groupBy('transactionId')
            ->limit($limit)
            ->offset($offset);

        try {
            $results = Arr::cast(Arr::pluck($this->queryStrategy->query($query), 'transactionId'), 'int');
        } catch (DatastoreErrorException $e) {
            $results = [];
        }

        $this->queryBuilder->reset();
        // TODO : investigate why join is not reset properly
        $this->queryBuilder->join = [];
        $this->clauseBuilder->reset();
        return $results;
    }
}