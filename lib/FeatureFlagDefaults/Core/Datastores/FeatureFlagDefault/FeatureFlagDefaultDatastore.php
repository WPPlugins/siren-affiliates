<?php

namespace Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\Interfaces\FeatureFlagDefaultDatastore as FeatureFlagDefaultDatastoreInterface;
use Siren\FeatureFlagDefaults\Core\Datastores\FeatureFlagDefault\Interfaces\FeatureFlagDefaultDatastoreHandler;
use Siren\FeatureFlagDefaults\Core\Models\FeatureFlagDefault;

class FeatureFlagDefaultDatastore implements FeatureFlagDefaultDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(protected FeatureFlagDefaultDatastoreHandler $handler)
    {
        $this->datastoreHandler = $handler;
    }

    /** @inheritDoc */
    public function all(): array
    {
        $rows = [];

        foreach ($this->handler->andWhere([], 100, null, 'id', 'ASC') as $row) {
            if ($row instanceof FeatureFlagDefault) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @inheritDoc */
    public function findByFlag(string $flag): ?FeatureFlagDefault
    {
        foreach ($this->handler->andWhere([['column' => 'flag', 'operator' => '=', 'value' => $flag]], 1, null, 'id', 'ASC') as $row) {
            if ($row instanceof FeatureFlagDefault) {
                return $row;
            }
        }

        return null;
    }
}
