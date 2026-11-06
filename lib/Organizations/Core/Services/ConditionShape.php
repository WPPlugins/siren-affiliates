<?php

namespace Siren\Organizations\Core\Services;

use InvalidArgumentException;

/**
 * Turns whatever a caller hands a datastore as "conditions" into the one shape
 * the query layer reads: a list of groups, each `['type' => 'AND'|'OR',
 * 'clauses' => [clause, ...]]`.
 *
 * The vendor query layer only reads the `clauses` key of each entry. An entry
 * that is a bare clause (`['column' => ..., 'operator' => ..., 'value' => ...]`)
 * has no `clauses` key, so it is skipped without a word. A caller that passed
 * only bare clauses therefore got a query with no WHERE at all, and the tenant
 * scope, which was added per group, had no group to attach to. This class is
 * the seam where Siren repairs that before the vendor code or the tenant
 * scope sees the conditions.
 *
 * Shapes accepted:
 *  - `[]`, which stays empty.
 *  - one bare clause, which becomes one AND group.
 *  - one group that is not wrapped in a list, which becomes a list of one.
 *  - a list that mixes groups and bare clauses. Neighbouring bare clauses are
 *    collected into one AND group, in place.
 *
 * Shapes refused, because they cannot be expressed and used to be dropped:
 *  - a group nested inside another group's clauses.
 *  - an entry that is neither a group nor a clause.
 *
 * @see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler
 * @see \Siren\Organizations\Service\Strategies\OrgTenantScopingStrategy
 */
final class ConditionShape
{
    /**
     * @param array<mixed> $conditions
     * @return array<int, array<string, mixed>> A list of groups.
     * @throws InvalidArgumentException When an entry cannot be read as a group or a clause.
     */
    public static function normalize(array $conditions): array
    {
        if ($conditions === []) {
            return [];
        }

        if (self::isClause($conditions)) {
            return [['type' => 'AND', 'clauses' => [$conditions]]];
        }

        if (self::isGroup($conditions)) {
            return [self::checkedGroup($conditions)];
        }

        $groups = [];
        $bare = [];

        foreach ($conditions as $entry) {
            if (self::isGroup($entry)) {
                if ($bare !== []) {
                    $groups[] = ['type' => 'AND', 'clauses' => $bare];
                    $bare = [];
                }
                $groups[] = self::checkedGroup($entry);
                continue;
            }

            if (self::isClause($entry)) {
                $bare[] = $entry;
                continue;
            }

            throw new InvalidArgumentException(
                \esc_html('A query condition must be a group with a "clauses" list or a clause with a "column". Got: '
                . self::describe($entry)
            ));
        }

        if ($bare !== []) {
            $groups[] = ['type' => 'AND', 'clauses' => $bare];
        }

        return $groups;
    }

    /**
     * Whether the group joins its clauses with OR.
     *
     * @param array<string, mixed> $group
     */
    public static function isOrGroup(array $group): bool
    {
        return strtoupper((string) ($group['type'] ?? 'AND')) === 'OR';
    }

    /**
     * Whether the group is joined to the group before it with OR.
     *
     * @param array<string, mixed> $group
     */
    public static function joinsWithOr(array $group): bool
    {
        return strtoupper((string) ($group['groupType'] ?? 'AND')) === 'OR';
    }

    /**
     * @param mixed $entry
     */
    private static function isGroup($entry): bool
    {
        return is_array($entry) && array_key_exists('clauses', $entry) && is_array($entry['clauses']);
    }

    /**
     * @param mixed $entry
     */
    private static function isClause($entry): bool
    {
        return is_array($entry) && !array_key_exists('clauses', $entry) && array_key_exists('column', $entry);
    }

    /**
     * @param array<string, mixed> $group
     * @return array<string, mixed>
     */
    private static function checkedGroup(array $group): array
    {
        foreach ($group['clauses'] as $clause) {
            if (!self::isClause($clause)) {
                throw new InvalidArgumentException(
                    \esc_html('A condition group may only hold clauses with a "column". Nested groups are not supported. Got: '
                    . self::describe($clause)
                ));
            }
        }

        if (!array_key_exists('type', $group)) {
            $group = ['type' => 'AND'] + $group;
        }
        $group['clauses'] = array_values($group['clauses']);

        return $group;
    }

    /**
     * @param mixed $entry
     */
    private static function describe($entry): string
    {
        $encoded = json_encode($entry, JSON_PARTIAL_OUTPUT_ON_ERROR);

        return substr($encoded === false ? gettype($entry) : $encoded, 0, 200);
    }
}
