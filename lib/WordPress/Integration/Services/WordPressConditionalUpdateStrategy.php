<?php

namespace Siren\WordPress\Integration\Services;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Interfaces\ConditionalUpdateStrategy;

/**
 * WordPress implementation of the conditional update via $wpdb: one UPDATE
 * whose WHERE holds the key columns and every guard, so the database checks
 * them against the row as it is when the statement takes its lock, and the
 * answer is the rows this call changed.
 *
 * @see \Siren\Core\Interfaces\ConditionalUpdateStrategy
 */
class WordPressConditionalUpdateStrategy implements ConditionalUpdateStrategy
{
    /** @inheritDoc */
    public function updateWhere(string $tableName, array $set, array $where, array $guards = []): int
    {
        if ($set === [] || $where === []) {
            throw new InvalidArgumentException('A conditional update needs a column to set and a row to pick.');
        }

        $assignments = [];
        $conditions = [];
        $args = [];

        foreach ($set as $column => $value) {
            if ($value === null) {
                $assignments[] = self::name((string) $column) . ' = NULL';
                continue;
            }

            $assignments[] = self::name((string) $column) . ' = ' . self::placeholder($value);
            $args[] = $value;
        }

        foreach ($where as $column => $value) {
            $conditions[] = self::name((string) $column) . ' = ' . self::placeholder($value);
            $args[] = $value;
        }

        foreach ($guards as [$column, $operator, $value]) {
            $name = self::name($column);

            switch ($operator) {
                case 'in':
                    if (!is_array($value)) {
                        throw new InvalidArgumentException(\esc_html("The in guard on {$column} needs a list."));
                    }

                    if ($value === []) {
                        // Nothing can be in an empty list, so no row matches.
                        return 0;
                    }

                    $conditions[] = $name . ' IN (' . implode(',', array_map(static fn($item): string => self::placeholder($item), $value)) . ')';
                    array_push($args, ...$value);
                    break;
                case 'is_null':
                    $conditions[] = $name . ' IS NULL';
                    break;
                case 'null_or_<':
                    if (!is_int($value) && !is_string($value)) {
                        throw new InvalidArgumentException(\esc_html("The guard on {$column} needs a value."));
                    }

                    $conditions[] = '(' . $name . ' IS NULL OR ' . $name . ' < ' . self::placeholder($value) . ')';
                    $args[] = $value;
                    break;
                case '=':
                case '<':
                case '<=':
                case '>':
                case '>=':
                    if (!is_int($value) && !is_string($value)) {
                        throw new InvalidArgumentException(\esc_html("The guard on {$column} needs a value."));
                    }

                    $conditions[] = $name . ' ' . $operator . ' ' . self::placeholder($value);
                    $args[] = $value;
                    break;
                default:
                    throw new InvalidArgumentException(\esc_html("Unknown guard operator {$operator}."));
            }
        }

        // $wpdb is the platform's own connection. This class is the
        // WordPress binding of the seam, the one place it belongs.
        /** @phpstan-ignore phpnomad.general.globalKeyword */
        global $wpdb;

        if (!isset($wpdb)) {
            throw new DatastoreErrorException('No database connection is available.');
        }

        // Table and column names come from table definitions in code, never
        // from a request, so they are interpolated as the core table
        // strategies do. The guards in the UPDATE are what make it hold under
        // concurrency, and the framework's query strategy updates by key alone.
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
        $changed = $wpdb->query($wpdb->prepare(
            'UPDATE ' . self::name($tableName) . ' SET ' . implode(', ', $assignments) . ' WHERE ' . implode(' AND ', $conditions),
            ...$args
        ));
        // phpcs:enable

        if ($changed === false) {
            throw new DatastoreErrorException(\esc_html('Failed to execute query: ' . $wpdb->last_error));
        }

        return (int) $changed;
    }

    private static function name(string $identifier): string
    {
        return '`' . str_replace('`', '', $identifier) . '`';
    }

    private static function placeholder(mixed $value): string
    {
        return is_int($value) ? '%d' : '%s';
    }
}
