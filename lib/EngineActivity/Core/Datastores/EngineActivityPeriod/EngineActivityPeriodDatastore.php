<?php

namespace Siren\EngineActivity\Core\Datastores\EngineActivityPeriod;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\EngineActivity\Core\Datastores\EngineActivityPeriod\Interfaces\EngineActivityPeriodDatastoreHandler;
use Siren\EngineActivity\Core\Interfaces\EngineActivityPeriodDatastore as EngineActivityPeriodDatastoreInterface;

/**
 * Concrete datastore implementation for engine-activity period aggregates.
 *
 * @see EngineActivityPeriodDatastoreHandler
 */
class EngineActivityPeriodDatastore implements EngineActivityPeriodDatastoreInterface
{
    use \Siren\Core\Support\WithAtomicIncrementDecorator;
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * The decorator traits declare this property as {@see Datastore}; it must
     * keep that type — re-declaring it narrower fatals at trait composition.
     */
    protected Datastore $datastoreHandler;

    public function __construct(EngineActivityPeriodDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
