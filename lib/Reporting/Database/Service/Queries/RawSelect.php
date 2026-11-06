<?php

namespace Siren\Reporting\Database\Service\Queries;

use Siren\Vendor\PHPNomad\Database\Exceptions\QueryBuilderException;
use Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;

/**
 * A finished SELECT, handed to the platform's query strategy as a query
 * builder.
 *
 * The query strategy runs whatever a builder builds. The framework's builder
 * cannot sum one column times another or join a table to a grouped
 * subquery, which the program summary needs, so {@see ScopedTables} writes
 * that SQL itself and this class carries it. Every value in it comes from a
 * clause builder, which escapes it, or from the code.
 *
 * It only carries SQL. Calling any building method is a mistake and throws.
 */
final class RawSelect implements QueryBuilder
{
    public function __construct(private readonly string $sql)
    {
    }

    public function build(): string
    {
        return $this->sql;
    }

    public function select(string $field, string ...$fields)
    {
        throw $this->unsupported();
    }

    public function from(Table $table)
    {
        throw $this->unsupported();
    }

    public function where(?ClauseBuilder $clauseBuilder)
    {
        throw $this->unsupported();
    }

    public function leftJoin(Table $table, string $column, string $onColumn)
    {
        throw $this->unsupported();
    }

    public function rightJoin(Table $table, string $column, string $onColumn)
    {
        throw $this->unsupported();
    }

    public function groupBy(string $column, string ...$columns)
    {
        throw $this->unsupported();
    }

    public function sum(string $fieldToSum, ?string $alias = null)
    {
        throw $this->unsupported();
    }

    public function count(string $fieldToCount, ?string $alias = null)
    {
        throw $this->unsupported();
    }

    public function limit(int $limit)
    {
        throw $this->unsupported();
    }

    public function offset(int $offset)
    {
        throw $this->unsupported();
    }

    public function orderBy(string $field, string $order)
    {
        throw $this->unsupported();
    }

    public function reset()
    {
        return $this;
    }

    public function resetClauses(string $clause, string ...$clauses)
    {
        return $this;
    }

    public function useTable(Table $table)
    {
        throw $this->unsupported();
    }

    private function unsupported(): QueryBuilderException
    {
        return new QueryBuilderException('A finished SELECT cannot be built on.');
    }
}
