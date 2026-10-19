<?php

namespace Siren\Collaborators\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;

//TODO: MOVE THIS INTO A CONTROLLER WITH A REST ENDPOINT.
// THESE REPORTS SHOULD BE FETCHED HEADLESS BECAUSE OF PERFORMANCE BUT ALSO BECAUSE IT USES THE QUERY BUILDER DIRECTLY.
class RewardReportService
{
    protected QueryBuilder $queryBuilder;
    protected ObligationsTable $obligationsTable;
    protected QueryStrategy $queryStrategy;
    protected ClauseBuilder $clauseBuilder;
    protected DatabaseServiceProvider $serviceProvider;

    public function __construct(DatabaseServiceProvider $serviceProvider, ClauseBuilder $clauseBuilder, QueryStrategy $queryStrategy, QueryBuilder $queryBuilder, ObligationsTable $table)
    {
        $this->serviceProvider = $serviceProvider;
        $this->obligationsTable = $table;
    }

    protected function initQuery(Table $table): QueryBuilder
    {
        return $this->serviceProvider->queryBuilder->reset()->useTable($table)->from($table);
    }

    protected function initClauseBuilder(Table $table): ClauseBuilder
    {
        return $this->serviceProvider->clauseBuilder->reset()->useTable($table);
    }

    /**
     * Returns aggregated obligation totals grouped by award type for the specified collaborator and status.
     *
     * @param string $status
     * @param Collaborator $collaborator
     * @return array
     */
    public function getObligationTotalsByType(string $status, Collaborator $collaborator)
    {
        $query = $this->initQuery($this->obligationsTable)
            ->groupBy('awardType')
            ->select('awardType')
            ->sum('value', 'total')
            ->where(
                $this->initClauseBuilder($this->obligationsTable)
                ->andWhere('status', '=', $status)
                ->andWhere('collaboratorId', '=', $collaborator->getId())
            );

        try {
            $results = $this->serviceProvider->queryStrategy->query($query);
        } catch (RecordNotFoundException $e) {
            $results = [];
        }

        Arr::sort($results, fn(array $a, array $b) => $a['awardType'] <=> $b['awardType']);

        return $results;
    }
}