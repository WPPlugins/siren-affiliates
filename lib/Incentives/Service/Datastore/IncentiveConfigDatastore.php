<?php

namespace Siren\Incentives\Service\Datastore;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Configs\Core\Models\Config;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore as IncentiveConfigDatastoreInterface;

class IncentiveConfigDatastore implements IncentiveConfigDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        ConfigDatastore $config
    )
    {
        $this->datastoreHandler = $config;
    }

    /**
     * @inheritDoc
     */
    public function getConfig(int $programId, string $key, $default = null)
    {
        return $this->datastoreHandler->getConfigValue('incentive', $programId, $key, $default);
    }

    /**
     * @inheritDoc
     */
    public function setConfig(int $programId, string $key, $value)
    {
        $this->datastoreHandler->setConfig('incentive', $programId, $key, $value);

        return $this;
    }

    /**
     * @param int $programId
     * @return Config[]
     * @throws DatastoreErrorException
     */
    public function getConfigs(int $programId): array
    {
        return $this->datastoreHandler->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => 'incentive'],
            ['column' => 'subtype', 'operator' => '=','value' => $programId]
        ]);
    }

    /**
     * @inheritDoc
     */
    public function deleteConfig(int $programId, string $key)
    {
        $this->datastoreHandler->deleteConfig('incentive', $programId, $key);
    }
}