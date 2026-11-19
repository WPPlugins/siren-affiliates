<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy as CoreQueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Traits\CanQueryWordPressDatabase;

class QueryStrategy implements CoreQueryStrategy
{
    use CanQueryWordPressDatabase;

    /** @inheritDoc */
    public function query(QueryBuilder $builder): array
    {
        return $this->wpdbGetResults($builder);
    }

    /** @inheritDoc */
    public function insert(Table $table, array $data): array
    {
        return $this->wpdbInsert($table, $data);
    }

    /** @inheritDoc */
    public function delete(Table $table, array $ids): void
    {
        $this->wpdbDelete($table, $ids);
    }

    /** @inheritDoc */
    public function update(Table $table, array $where, array $data): void
    {
        $this->wpdbUpdate($table, $data, $where);
    }

    /** @inheritDoc */
    public function estimatedCount(Table $table): int
    {
        global $wpdb;
        $rows = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table->getName()));

        if ($rows !== null) {
            return (int)$rows;
        } else {
            throw new DatastoreErrorException('Something went wrong when fetching the record count');
        }
    }
}
