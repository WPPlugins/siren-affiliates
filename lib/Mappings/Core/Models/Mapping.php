<?php

namespace Siren\Mappings\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

final class Mapping implements DataModel
{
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
}
