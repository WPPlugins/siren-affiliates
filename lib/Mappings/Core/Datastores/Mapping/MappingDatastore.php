<?php
namespace Siren\Mappings\Core\Datastores\Mapping;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore as MappingDatastoreInterface;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastoreHandler;
use Siren\Mappings\Core\Models\Mapping;

class MappingDatastore implements MappingDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        MappingDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function getByLocalId(int $localId, string $localType, string $externalType): Mapping
    {
        $models = $this->datastoreHandler->andWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $localId],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType],
            ['column' => 'externalType', 'operator' => '=', 'value' => $externalType]
        ]);

        if(empty($models)){
            throw new RecordNotFoundException('The local mapping could not be found.');
        }

        return Arr::get($models, 0);
    }

    /** @inheritDoc */
    public function getByExternalId($externalId, string $externalType, string $localType): Mapping
    {
        $models = $this->datastoreHandler->andWhere([
            ['column' => 'externalId', 'operator' => '=', 'value' => $externalId],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType],
            ['column' => 'externalType', 'operator' => '=', 'value' => $externalType]
        ]);

        if(empty($models)){
            throw new RecordNotFoundException('The external mapping could not be found.');
        }

        return Arr::get($models, 0);
    }

    /** @inheritDoc */
    public function deleteMappingsForLocalId(int $localId, string $localType): void
    {
        $this->datastoreHandler->deleteWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $localId],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType]
        ]);
    }

    /** @inheritDoc */
    public function deleteMappingsForExternalId(int $externalId, string $externalType): void
    {
        $this->datastoreHandler->deleteWhere([
            ['column' => 'externalId', 'operator' => '=', 'value' => $externalId],
            ['column' => 'externalType', 'operator' => '=', 'value' => $externalType]
        ]);
    }

    /** @inheritDoc */
    public function find(int $localId, string $localType, int $externalId, string $externalType): Mapping
    {
        $models = $this->datastoreHandler->andWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $localId],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType],
            ['column' => 'externalId', 'operator' => '=', 'value' => $externalId],
            ['column' => 'externalType', 'operator' => '=', 'value' => $externalType]
        ]);

        if(empty($models)){
            throw new RecordNotFoundException('The mapping could not be found.');
        }

        return Arr::get($models, 0);
    }

    /** @inheritDoc */
    public function delete(int $localId, string $localType, int $externalId, string $externalType): void
    {
        $this->deleteWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $localId],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType],
            ['column' => 'externalId', 'operator' => '=', 'value' => $externalId],
            ['column' => 'externalType', 'operator' => '=', 'value' => $externalType]
        ]);
    }
}