<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Strategies;

use Siren\Vendor\PHPNomad\Database\Interfaces\CoordinatedQueryStrategy as CoreCoordinatedQueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy as CoreQueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Exceptions\UnsupportedCoordinationException;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Strategies\OperationQueryStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Builders\MySqlClauseBuilder;
use Siren\Vendor\PHPNomad\MySql\Integration\Builders\QueryBuilder;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\CoordinatedDatabaseStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\ProvidesOperationBuilders;

/** MySQL query coordination over one backend-owned database operation. */
final class CoordinatedQueryStrategy extends QueryStrategy implements CoreCoordinatedQueryStrategy, ProvidesOperationBuilders
{
    private CoordinatedDatabaseStrategy $coordinatedDatabaseStrategy;

    private ?OperationQueryStrategy $activeQueryStrategy = null;

    private ?DatabaseStrategy $activeDatabaseStrategy = null;

    public function __construct(
        CoordinatedDatabaseStrategy $db,
        TableSchemaService $tableSchemaService,
        \Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder $clauseBuilder
    ) {
        parent::__construct($db, $tableSchemaService, $clauseBuilder);
        $this->coordinatedDatabaseStrategy = $db;
    }

    /**
     * @template TResult
     * @param non-empty-array<string, int|string> $identity
     * @param non-empty-list<Table> $participants
     * @param callable(CoreQueryStrategy): TResult $operation
     * @return TResult
     */
    public function coordinate(
        Table $coordinationTable,
        array $identity,
        array $participants,
        callable $operation
    ) {
        return $this->coordinatedDatabaseStrategy->coordinate(
            $coordinationTable,
            $identity,
            $participants,
            function (DatabaseStrategy $database) use ($participants, $operation) {
                $delegate = new OperationBoundQueryStrategy(
                    $database,
                    $this->tableSchemaService,
                    new MySqlClauseBuilder()
                );
                $queryStrategy = new OperationQueryStrategy($delegate, $participants);
                $this->activeQueryStrategy = $queryStrategy;
                $this->activeDatabaseStrategy = $database;

                try {
                    return $operation($queryStrategy);
                } finally {
                    $this->activeQueryStrategy = null;
                    $this->activeDatabaseStrategy = null;
                    $queryStrategy->close();
                }
            }
        );
    }

    /** @return array{\PHPNomad\Database\Interfaces\QueryBuilder, \Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder} */
    public function createOperationBuilders(CoreQueryStrategy $queryStrategy): array
    {
        if (
            $queryStrategy !== $this->activeQueryStrategy
            || $this->activeDatabaseStrategy === null
        ) {
            throw new UnsupportedCoordinationException(
                'Operation builders require the exact active coordinated query strategy.'
            );
        }

        return [new QueryBuilder(), new MySqlClauseBuilder()];
    }
}
