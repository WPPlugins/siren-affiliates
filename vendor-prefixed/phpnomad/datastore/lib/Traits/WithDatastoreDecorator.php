<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Traits;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;

trait WithDatastoreDecorator
{
    /**
     * @var Datastore $datastoreHandler
     */
    /** @inheritDoc */
    public function findBy(string $field, $value): DataModel
    {
        return $this->datastoreHandler->findBy($field, $value);
    }

    /** @inheritDoc */
    public function create(array $attributes): DataModel
    {
        return $this->datastoreHandler->create($attributes);
    }

    /** @inheritDoc */
    public function updateCompound(array $ids, array $attributes): void
    {
        $this->datastoreHandler->updateCompound($ids, $attributes);
    }
}