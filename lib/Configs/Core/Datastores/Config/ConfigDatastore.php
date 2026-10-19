<?php

namespace Siren\Configs\Core\Datastores\Config;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore as ConfigDatastoreInterface;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastoreHandler;
use Siren\Configs\Core\Interfaces\ConfigValueProtector;
use Siren\Configs\Core\Models\Config;
use Siren\Configs\Core\Services\ProtectedConfigKeys;

class ConfigDatastore implements ConfigDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected Datastore $datastoreHandler;

    /** The same handler, typed for the stored-value lookup. */
    protected ConfigDatastoreHandler $configHandler;

    public function __construct(
        ConfigDatastoreHandler $datastoreHandler,
        protected ConfigValueProtector $protector,
        protected ProtectedConfigKeys $protectedKeys
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->configHandler = $datastoreHandler;
    }

    /**
     * @inheritDoc
     *
     * A credential is opened against the address asked for here, not the
     * stored row's spelling. The table's collation also returns rows that
     * differ in accents or character width, such as `strípe` for `stripe`,
     * and judging by that spelling would hand back whatever plain text was
     * put there.
     */
    public function getConfig(string $type, string $subtype, string $key, $default = null)
    {
        try {
            //TODO: REPLACE COLUMN NAMES IN QUERIES WITH ENUMS.
            // THAT WAY IF THE COLUMN NAMES CHANGE YOU HAVE A SINGLE SOURCE OF TRUTH TO CHANGE.
            $conditions = [
                ['column' => 'type', 'operator' => '=', 'value' => $type],
                ['column' => 'subtype', 'operator' => '=', 'value' => $subtype],
                ['column' => 'configKey', 'operator' => '=', 'value' => $key],
            ];

            if (!$this->protectedKeys->isProtected($type, $subtype, $key)) {
                /** @var Config[] $result */
                $result = $this->datastoreHandler->andWhere($conditions, 1);

                return empty($result) ? new Config($type, $subtype, $key, $default) : Arr::first($result);
            }

            /** @var Config[] $result */
            $result = $this->configHandler->whereStored([['type' => 'AND', 'clauses' => $conditions]], 1);

            if (empty($result)) {
                return new Config($type, $subtype, $key, $default);
            }

            return new Config($type, $subtype, $key, $this->protector->reveal($type, $subtype, $key, Arr::first($result)->getValue()));
        } catch (RecordNotFoundException $e) {
            return $default;
        }
    }

    /**
     * Gets all the configurations in the specific group.
     *
     * @param string $type
     * @param string $subtype
     * @return array
     * @throws DatastoreErrorException
     */
    public function getConfigGroup(string $type, string $subtype): array
    {
        $result = $this->datastoreHandler->andWhere([
            ['column' => 'type', 'operator' => '=', 'value' => $type],
            ['column' => 'subtype', 'operator' => '=', 'value' => $subtype],
        ]);

        return $result;
    }

    /**
     * @inheritDoc
     */
    public function getConfigValue(string $type, string $subtype, string $key, $default = null)
    {
        $result = $this->getConfig($type, $subtype, $key, $default);

        return $result instanceof Config ? $result->getValue() : $result;
    }

    /**
     * @inheritDoc
     */
    public function setConfig(string $type, string $subtype, string $key, $value): void
    {
        try {
            $this->datastoreHandler->updateCompound(['type' => $type, 'subtype' => $subtype, 'configKey' => $key], [
                'type' => $type,
                'subtype' => $subtype,
                'configKey' => $key,
                'value' => $value
            ]);
        } catch (RecordNotFoundException $e) {
            $this->datastoreHandler->create([
                'type' => $type,
                'subtype' => $subtype,
                'configKey' => $key,
                'value' => $value
            ]);
        }
    }

    /**
     * @inheritDoc
     */
    public function deleteConfig(string $type, string $subtype, string $key): void
    {
        $this->datastoreHandler->deleteWhere([
            ['column' => 'type', 'operator' => '=', 'value' => $type],
            ['column' => 'subtype', 'operator' => '=', 'value' => $subtype],
            ['column' => 'configKey', 'operator' => '=', 'value' => $key],
        ]);
    }
}