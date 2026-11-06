<?php

namespace Siren\Reporting\Database\Service\Queries;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Core\Services\ConditionShape;

/**
 * Writes SQL that reads several tables at once and keeps each table to the
 * current organization, as its datastore would.
 *
 * {@see from()} turns a table into a subquery that selects only the rows the
 * datastore would return for the same conditions: the tenant scope, the
 * member's Property scope and any read restriction, applied by the same
 * {@see TenantScopingStrategy}. Joining those subqueries can never reach
 * another organization's rows, whatever the outer query does.
 *
 * Each subquery names its table by the table's own alias inside, and its
 * values go through the platform's clause builder, which escapes them. Two
 * tables that share an alias, as conversions and engagements do, can be
 * joined because each alias stays inside its own subquery.
 *
 * It works the query and clause builders directly, outside a datastore,
 * because no datastore sums or joins across tables. Like
 * {@see \Siren\Programs\Database\Service\Services\FormerProgramGroups}, it
 * stays in the database layer and only reads.
 */
class ScopedTables
{
    public function __construct(
        protected DatabaseServiceProvider $database,
        protected TenantScopingStrategy $tenantScoping
    ) {
    }

    /**
     * A subquery selecting columns of the table's rows that the current
     * scope reads and that meet the conditions.
     *
     * @param list<string> $columns Column names on the table.
     * @param array<mixed> $conditions Conditions in the shape a datastore takes.
     */
    public function from(Table $table, array $columns, array $conditions = []): string
    {
        $alias = $table->getAlias();
        $selected = implode(', ', array_map(fn(string $column): string => "$alias.$column AS $column", $columns));
        $where = $this->where($table, $this->tenantScoping->decorateConditions(ConditionShape::normalize($conditions), $table));

        return "(SELECT $selected FROM {$table->getName()} AS $alias" . ($where === '' ? '' : " WHERE $where") . ')';
    }

    /**
     * One condition on the table's columns, as SQL that names the table by
     * its alias, for use where a subquery of that table is given the same
     * alias. Not scoped. Pair it with {@see from()}.
     *
     * @param mixed ...$values
     */
    public function condition(Table $table, string $column, string $operator, ...$values): string
    {
        /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope (the clause builder is what escapes each value, see the class doc) */
        return $this->clauseBuilder($table)->where($column, $operator, ...$values)->build();
    }

    /**
     * A moment as a quoted SQL date and time, for a comparison the clause
     * builder cannot write, such as a difference in the SELECT.
     */
    public function moment(DateTimeInterface $moment): string
    {
        $formatted = $moment->format('Y-m-d H:i:s');

        // Only digits, dashes, colons and a space can come out of the format,
        // but the check keeps anything else out of the SQL.
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $formatted) !== 1) {
            throw new \InvalidArgumentException('A moment must format as a date and time.');
        }

        return "'$formatted'";
    }

    /**
     * Runs a SELECT and returns its rows, or none when nothing matched.
     *
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    public function rows(string $sql): array
    {
        try {
            /** @phpstan-ignore phpnomad.database.scope (no datastore sums across tables, see the class doc) */
            $rows = $this->database->queryStrategy->query(new RawSelect($sql));
        } catch (RecordNotFoundException $e) {
            return [];
        }

        return array_values(array_map(fn($row): array => (array) $row, $rows));
    }

    /**
     * Builds condition groups into one SQL condition, as the framework's
     * datastore handler does, without the query around it.
     *
     * @param array<int, array<string, mixed>> $groups
     */
    protected function where(Table $table, array $groups): string
    {
        $outer = $this->clauseBuilder($table);
        $any = false;

        foreach ($groups as $group) {
            $clauses = $group['clauses'] ?? [];

            if (!is_array($clauses) || $clauses === []) {
                continue;
            }

            $type = strtoupper((string) ($group['type'] ?? 'AND')) === 'OR' ? 'OR' : 'AND';
            $inner = $this->clauseBuilder($table);
            $first = true;

            foreach ($clauses as $clause) {
                $column = $clause['column'];
                $operator = (string) $clause['operator'];
                $value = array_values(Arr::wrap($clause['value'] ?? []));

                if ($first) {
                    /** @phpstan-ignore phpnomad.database.scope (the clause builder is what escapes each value, see the class doc) */
                    $inner->where($column, $operator, ...$value);
                    $first = false;
                } elseif ($type === 'OR') {
                    /** @phpstan-ignore phpnomad.database.scope (as above) */
                    $inner->orWhere($column, $operator, ...$value);
                } else {
                    /** @phpstan-ignore phpnomad.database.scope (as above) */
                    $inner->andWhere($column, $operator, ...$value);
                }
            }

            if (strtoupper((string) ($group['groupType'] ?? 'AND')) === 'OR') {
                /** @phpstan-ignore phpnomad.database.scope (as above) */
                $outer->orGroup($type, $inner);
            } else {
                /** @phpstan-ignore phpnomad.database.scope (as above) */
                $outer->andGroup($type, $inner);
            }

            $any = true;
        }

        /** @phpstan-ignore phpnomad.database.scope (as above) */
        return $any ? $outer->build() : '';
    }

    protected function clauseBuilder(Table $table): ClauseBuilder
    {
        /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope (as above) */
        return (clone $this->database->clauseBuilder)->reset()->useTable($table);
    }
}
