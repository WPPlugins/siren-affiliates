<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Database;

/**
 * Replaces WithDatastoreWhereDecorator to:
 * 1. Convert simple key-value conditions to structured group format
 * 2. Wrap results in WhereResult for ->first() / ->findAll() chaining
 */
trait WhereDecorator
{
    public function where(array $conditions = [], ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): WhereResult
    {
        $normalized = self::normalizeConditions($conditions);
        $results = $this->datastoreHandler->where($normalized, $limit, $offset, $orderBy, $order);

        return new WhereResult($results);
    }

    public function andWhere(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): WhereResult
    {
        $flat = self::flattenToClauseArray($conditions);
        $results = $this->datastoreHandler->andWhere($flat, $limit, $offset, $orderBy, $order);

        return new WhereResult($results);
    }

    public function orWhere(array $conditions, ?int $limit = null, ?int $offset = null, ?string $orderBy = null, string $order = 'ASC'): WhereResult
    {
        $flat = self::flattenToClauseArray($conditions);
        $results = $this->datastoreHandler->orWhere($flat, $limit, $offset, $orderBy, $order);

        return new WhereResult($results);
    }

    public function deleteWhere(array $conditions): void
    {
        // Handler's deleteWhere calls andWhere which wraps in group format itself.
        // Pass flat clause arrays directly (column/operator/value).
        $flat = self::flattenToClauseArray($conditions);
        $this->datastoreHandler->deleteWhere($flat);
    }

    /**
     * Converts conditions to flat clause array format (column/operator/value dicts).
     * The handler's deleteWhere → andWhere wraps in group format itself,
     * so we must NOT pass already-grouped conditions.
     */
    protected static function flattenToClauseArray(array $conditions): array
    {
        if (empty($conditions)) {
            return [];
        }

        $first = reset($conditions);

        // Already flat clause array
        if (is_array($first) && isset($first['column'])) {
            return $conditions;
        }

        // Grouped format — extract clauses from first group
        if (is_array($first) && isset($first['clauses'])) {
            return $first['clauses'];
        }

        // Simple key-value — convert to clause array
        $clauses = [];
        foreach ($conditions as $column => $value) {
            if ($value === null) {
                $clauses[] = ['column' => $column, 'operator' => 'IS NULL'];
            } else {
                $clauses[] = ['column' => $column, 'operator' => '=', 'value' => $value];
            }
        }

        return $clauses;
    }

    /**
     * Converts simple key-value conditions to the structured group format
     * expected by the PHPNomad DB handler.
     *
     * Accepts either:
     *   ['status' => 'active', 'type' => 'foo']  (simple key-value)
     *   [['type' => 'AND', 'clauses' => [...]]]   (already structured)
     *   []                                         (empty / no conditions)
     */
    protected static function normalizeConditions(array $conditions): array
    {
        if (empty($conditions)) {
            return [];
        }

        // Already structured: first element has 'clauses' key
        $first = reset($conditions);
        if (is_array($first) && isset($first['clauses'])) {
            return $conditions;
        }

        // Already structured: first element has 'column' key (flat clause array)
        if (is_array($first) && isset($first['column'])) {
            return [
                [
                    'type' => 'AND',
                    'clauses' => $conditions,
                ],
            ];
        }

        // Simple key-value: convert to structured
        $clauses = [];
        foreach ($conditions as $column => $value) {
            if ($value === null) {
                $clauses[] = ['column' => $column, 'operator' => 'IS NULL'];
            } else {
                $clauses[] = ['column' => $column, 'operator' => '=', 'value' => $value];
            }
        }

        return [
            [
                'type' => 'AND',
                'clauses' => $clauses,
            ],
        ];
    }
}
