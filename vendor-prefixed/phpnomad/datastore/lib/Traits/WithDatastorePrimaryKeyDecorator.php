<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Traits;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

trait WithDatastorePrimaryKeyDecorator
{
    protected Datastore $datastoreHandler;

    public function find($id): DataModel
    {
        return $this->datastoreHandler->find($id);
    }

    public function findMultiple(array $ids): array
    {
        return $this->datastoreHandler->findMultiple($ids);
    }

    public function update($id, array $attributes): void
    {
        $this->datastoreHandler->update($id, $attributes);
    }

    public function delete($id): void
    {
        $this->datastoreHandler->delete($id);
    }

    public function findIds(array $conditions, ?int $limit = null, ?int $offset = null): array
    {
        return $this->datastoreHandler->findIds($conditions, $limit, $offset);
    }
}