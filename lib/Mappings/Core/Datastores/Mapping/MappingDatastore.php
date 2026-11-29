<?php
namespace Siren\Mappings\Core\Datastores\Mapping;

use InvalidArgumentException;
use LogicException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Core\Support\DuplicateKeyError;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\CanInsertUnique;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore as MappingDatastoreInterface;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastoreHandler;
use Siren\Mappings\Core\Models\Mapping;

class MappingDatastore implements MappingDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected Datastore $datastoreHandler;
    protected MappingDatastoreHandler $mappingHandler;

    public function __construct(
        MappingDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->mappingHandler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function createUnique(array $attributes): DataModel
    {
        $attributes['uniqueKey'] = Mapping::uniqueKeyFor(
            (string) ($attributes['localType'] ?? ''),
            (string) ($attributes['externalType'] ?? ''),
            (string) ($attributes['externalId'] ?? '')
        );

        try {
            // A database handler sends the insert straight to the database,
            // which is the only thing that can make a second insert wait for
            // the first request and then answer for certain. See CanInsertUnique.
            if ($this->datastoreHandler instanceof CanInsertUnique) {
                return $this->datastoreHandler->insertUnique($attributes);
            }

            return $this->datastoreHandler->create($attributes);
        } catch (DuplicateEntryException $e) {
            // The datastore's own look before the insert found the key.
            throw $e;
        } catch (DatastoreErrorException $e) {
            // Two inserts passed that look together and the database refused
            // the second. The driver reports it as a generic failure.
            if (DuplicateKeyError::matches($e, Mapping::UNIQUE_KEY_INDEX)) {
                throw new DuplicateEntryException('The external record is already mapped.', 0, $e); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            }

            throw $e;
        }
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
    public function findUniqueByExternalIdentity(string $externalId, string $externalType, string $localType): ?Mapping
    {
        $models = $this->mappingHandler->andWhere([
            ['column' => 'externalId', 'operator' => '=', 'value' => $externalId],
            ['column' => 'externalType', 'operator' => '=', 'value' => $externalType],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType],
        ]);

        if (count($models) > 1) {
            throw new LogicException('External identity maps to multiple records.');
        }

        $mapping = $models[0] ?? null;
        if ($mapping === null) {
            return null;
        }
        if (!$mapping instanceof Mapping) {
            throw new LogicException('External identity lookup returned an invalid mapping.');
        }
        $this->assertExternalIdentity($mapping, $externalId, $externalType, $localType);

        return $mapping;
    }

    private function assertExternalIdentity(
        Mapping $mapping,
        string $externalId,
        string $externalType,
        string $localType
    ): void {
        if ((string) $mapping->getExternalId() !== $externalId
            || $mapping->getExternalType() !== $externalType
            || $mapping->getLocalType() !== $localType
        ) {
            throw new LogicException('External identity lookup matched a different mapping identity.');
        }
    }

    /** @inheritDoc */
    public function validateExternalIdentity(string $externalId, string $externalType): void
    {
        if (strlen($externalId) > Mapping::EXTERNAL_ID_MAX_LENGTH
            || strlen($externalType) > Mapping::EXTERNAL_TYPE_MAX_LENGTH
        ) {
            throw new InvalidArgumentException('External identity exceeds the mapping column length.');
        }
    }

    /** @inheritDoc */
    public function deleteMappingsForLocalId(int $localId, string $localType): void
    {
        if (in_array($localType, Mapping::DELETE_REMOVES_MAPPINGS, true)) {
            $this->rememberDeletedMoves($localId, $localType);
        }

        $this->datastoreHandler->deleteWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $localId],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType]
        ]);
    }

    /**
     * Keeps a note of each store row this record was copied from, because the
     * mappings that say so are about to go ({@see Mapping::DELETED_TYPE_PREFIX}).
     *
     * @throws DatastoreErrorException
     */
    protected function rememberDeletedMoves(int $localId, string $localType): void
    {
        /** @var \Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel[] $mappings */
        $mappings = $this->mappingHandler->andWhere([
            ['column' => 'localId', 'operator' => '=', 'value' => $localId],
            ['column' => 'localType', 'operator' => '=', 'value' => $localType],
        ]);

        foreach ($mappings as $mapping) {
            if (!$mapping instanceof Mapping || !str_starts_with($mapping->getExternalType(), Mapping::MOVED_TYPE_PREFIX)) {
                continue;
            }

            try {
                $this->createUnique([
                    'localId' => 0,
                    'localType' => $localType,
                    'externalId' => $mapping->getExternalId(),
                    'externalType' => Mapping::DELETED_TYPE_PREFIX . substr($mapping->getExternalType(), strlen(Mapping::MOVED_TYPE_PREFIX)),
                ]);
            } catch (DuplicateEntryException $e) {
                // Noted when an earlier copy of the row was deleted.
            }
        }
    }

    /** @inheritDoc */
    public function deleteMatching(array $conditions): void
    {
        $this->datastoreHandler->deleteWhere($conditions);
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
