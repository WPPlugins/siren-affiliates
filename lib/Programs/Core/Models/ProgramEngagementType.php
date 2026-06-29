<?php

namespace Siren\Programs\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A program × engagement-type pairing. Names which engagement-trigger
 * strategy this program participates in, and which calculation strategy
 * decides who gets engagements (and how much) when that trigger fires.
 *
 * Calculation args (e.g. `value` for the `fixed` calc) are NOT stored on
 * this row — they live in `wp_siren_configs` keyed
 * `(type='programEngagementTypeArg', subtype=<this row's id>,
 *   configKey=<argName>)`. The calc loads them itself.
 */
class ProgramEngagementType implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $programId;
    protected string $engagementType;
    protected string $calculationType;

    public function __construct(
        int    $id,
        int    $programId,
        string $engagementType,
        string $calculationType
    )
    {
        $this->id = $id;
        $this->programId = $programId;
        $this->engagementType = $engagementType;
        $this->calculationType = $calculationType;
    }

    public function getProgramId(): int
    {
        return $this->programId;
    }

    public function getEngagementType(): string
    {
        return $this->engagementType;
    }

    /**
     * Identifier of the registered EngagementCalculation that decides
     * scoring for this program × engagement type. Default is `'fixed'`.
     */
    public function getCalculationType(): string
    {
        return $this->calculationType;
    }
}
