<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Abstracts;

use Siren\Vendor\PHPNomad\Database\Interfaces\DatabaseHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Database\Traits\WithDatastoreHandlerMethods;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

abstract class IdentifiableDatabaseDatastoreHandler implements DatabaseHandler, Datastore, DatastoreHasPrimaryKey, DatastoreHasWhere, DatastoreHasCounts
{
    use WithDatastoreHandlerMethods;

    protected DatabaseServiceProvider $serviceProvider;
    protected TableSchemaService $tableSchemaService;

    /** @inheritDoc */
    public function find($id): DataModel
    {
        return $this->findFromCompound(['id' => $id]);
    }

    /** @inheritDoc */
    public function findMultiple(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        return $this->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => $ids]]);
    }

    /** @inheritDoc */
    public function delete($id): void
    {
        $this->deleteWhere([['column' => 'id', 'operator' => '=', 'value' => $id]]);
    }

    /** @inheritDoc */
    public function update($id, array $attributes): void
    {
        $this->updateCompound(['id' => $id], $attributes);
    }
}
