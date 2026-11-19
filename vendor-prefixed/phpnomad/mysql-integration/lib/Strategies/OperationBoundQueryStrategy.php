<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Strategies;

use Siren\Vendor\PHPNomad\Database\Exceptions\QueryBuilderException;
use Siren\Vendor\PHPNomad\Database\Exceptions\UnsupportedCoordinationException;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\CanBuildWithDatabaseStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

/** Query operations fixed to the backend owned by one coordinated attempt. */
final class OperationBoundQueryStrategy extends QueryStrategy
{
    /** @return array<array-key, mixed> */
    public function query(QueryBuilder $builder): array
    {
        if (!$builder instanceof CanBuildWithDatabaseStrategy) {
            throw new UnsupportedCoordinationException('Coordinated queries need a resource-bound query builder.');
        }

        try {
            $query = $builder->buildWithDatabaseStrategy($this->db);
            /** @var array<array-key, mixed> $result */
            $result = $this->db->query($query);
        } catch (QueryBuilderException $e) {
            throw new DatastoreErrorException(\esc_html('Get results failed. Invalid query: ' . $e->getMessage()), 500, $e);
        }

        if (empty($result)) {
            throw new RecordNotFoundException();
        }

        return $result;
    }

    /**
     * Insert through the owned backend without starting or ending a transaction.
     *
     * @param array<string, mixed> $data
     * @return array<string, int>
     */
    public function insert(Table $table, array $data): array
    {
        $columns = Arr::process($data)
            ->keys()
            ->map(fn (string $column): string => $this->db->parse('?n', $column))
            ->setSeparator(',')
            ->toString();

        $placeholders = Arr::process($data)
            ->map(fn () => '?s')
            ->setSeparator(',')
            ->toString();

        $query = $this->db->parse(
            "INSERT INTO ?n ($columns) VALUES ($placeholders)",
            $table->getName(),
            ...Arr::values($data)
        );

        $this->db->query($query);

        return $this->resolveInsertIdentity($table, $data);
    }
}
