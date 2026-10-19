<?php

namespace Siren\Organizations\Service\Traits;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

/**
 * Checks that ids exist in another table, inside the caller's tenant scope.
 *
 * A junction handler uses this before it writes a binding row, to confirm
 * that both sides of the binding are real. The check used to be a bare
 * `id IN (...)` against the other table, which any organization's ids pass,
 * so one organization could bind another's collaborators to its own programs
 * and distributors. The conditions now go through the tenant scoping
 * strategy, the same one every other read uses.
 *
 * For use in a {@see \Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler}.
 */
trait ValidatesScopedIds
{
    /**
     * @param Table $table The table the ids must exist in.
     * @param int|string ...$ids
     * @return bool True when every id is a row of $table in the caller's scope.
     * @throws RecordNotFoundException When the lookup itself fails.
     */
    protected function validateIds(Table $table, ...$ids): bool
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            return true;
        }

        $conditions = $this->tenantScoping->decorateConditions(
            [['type' => 'AND', 'clauses' => [['column' => 'id', 'operator' => 'IN', 'value' => $ids]]]],
            $table
        );

        $queryBuilder = (clone $this->serviceProvider->queryBuilder)->reset()->from($table);
        $clauseBuilder = (clone $this->serviceProvider->clauseBuilder)->reset()->useTable($table);

        // The scoping strategy only ever adds AND groups of AND clauses to a
        // single AND group, so the groups flatten into one AND chain.
        foreach ($conditions as $group) {
            foreach (Arr::get($group, 'clauses') ?? [] as $clause) {
                $clauseBuilder->andWhere(
                    Arr::get($clause, 'column'),
                    Arr::get($clause, 'operator'),
                    ...array_values(Arr::wrap(Arr::get($clause, 'value')))
                );
            }
        }

        try {
            $queryBuilder->select('id')->where($clauseBuilder);

            return count($ids) === count($this->serviceProvider->queryStrategy->query($queryBuilder));
        } catch (RecordNotFoundException $e) {
            return false;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RecordNotFoundException('Could not validate IDs');
        }
    }
}
