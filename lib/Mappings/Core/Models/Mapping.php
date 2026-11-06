<?php

namespace Siren\Mappings\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

final class Mapping implements DataModel
{
    public const EXTERNAL_ID_MAX_LENGTH = 32;
    public const EXTERNAL_TYPE_MAX_LENGTH = 255;

    /** What a store's move remembers a copied row under, before the store's source. */
    public const MOVED_TYPE_PREFIX = 'wpmig:';

    /**
     * What remembers that a copied record was deleted here, before the store's
     * source. It holds the store's row id and the kind of record, with local
     * id 0, so nothing personal stays and deleting the record's mappings can't
     * reach it. A move run after the store switched over leaves such a record
     * deleted.
     */
    public const DELETED_TYPE_PREFIX = 'wpmig-deleted:';

    /** The kinds of record whose delete removes their mappings. */
    public const DELETE_REMOVES_MAPPINGS = ['collaborator', 'conversion', 'opportunity', 'transaction'];

    /**
     * Name of the UNIQUE index on the `uniqueKey` column.
     *
     * @see \Siren\Mappings\Database\Service\Datastores\Mapping\MappingsTable
     */
    public const UNIQUE_KEY_INDEX = 'unique_key_unique';

    /**
     * Name of the index that finds a mapping from its external record.
     *
     * @see \Siren\Mappings\Database\Service\Datastores\Mapping\MappingsTable
     */
    public const EXTERNAL_LOOKUP_INDEX = 'external_lookup_index';

    /** Length of a unique key: a SHA-1 in hex. */
    public const UNIQUE_KEY_LENGTH = 40;

    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected int $collaboratorId;

    //TODO: SET UP MODEL PROPERTIES
    protected int $localId;
    protected $externalId;
    protected string $localType;
    protected string $externalType;

    public function __construct(
        int $localId,
        $externalId,
        string $localType,
        string $externalType
    ) {
        $this->localId      = $localId;
        $this->externalId   = $externalId;
        $this->localType    = $localType;
        $this->externalType = $externalType;
    }

    /**
     * Returns the local identifier for this mapping.
     *
     * @return int
     */
    public function getLocalId(): int
    {
        return $this->localId;
    }

    /**
     * Returns the external identifier for this mapping.
     *
     * @return string|int
     */
    public function getExternalId()
    {
        return $this->externalId;
    }

    public function getLocalType(): string
    {
        return $this->localType;
    }

    /**
     * Returns the external type identifier for this mapping.
     *
     * @return string
     */
    public function getExternalType(): string
    {
        return $this->externalType;
    }

    /** @inheritDoc */
    public function getIdentity(): array
    {
        return [
            'localId'      => $this->getLocalId(),
            'externalId'   => $this->getExternalId(),
            'localType'    => $this->getLocalType(),
            'externalType' => $this->getExternalType(),
        ];
    }

    /**
     * The value stored in `uniqueKey` for a mapping that must be the only one
     * of its kind for an external record.
     *
     * Most mappings may repeat an external id. One WooCommerce product maps to
     * every collaborator who owns it, for example. A table-wide UNIQUE index
     * on the external identity would refuse those. So the uniqueness is opt-in:
     * a mapping that must be single stores this key, the column is NULL for
     * every other mapping, and the index ignores NULLs.
     *
     * A hash, because the external type alone can be 255 characters and the
     * indexed value has to stay short.
     */
    public static function uniqueKeyFor(string $localType, string $externalType, string $externalId): string
    {
        return sha1($localType . '|' . $externalType . '|' . $externalId);
    }
}
