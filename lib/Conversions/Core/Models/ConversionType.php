<?php

namespace Siren\Conversions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleStringIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleStringIdentity;
use Siren\Core\Core\Interfaces\HasSupportedIncentives;

class ConversionType implements DataModel, HasSingleStringIdentity, HasSupportedIncentives
{
    use WithSingleStringIdentity;

    protected string $label;
    protected string $singularLabel;

    /**
     * @var string[]
     */
    protected array $supportedIncentives;

    /**
     * @param string $id
     * @param string $label
     * @param string $singularLabel
     * @param string[] $supportedIncentives Array of incentive type IDs that support this conversion type
     */
    public function __construct(string $id, string $label, string $singularLabel, array $supportedIncentives = [])
    {
        $this->id = $id;
        $this->label = $label;
        $this->singularLabel = $singularLabel;
        $this->supportedIncentives = $supportedIncentives;
    }

    /**
     * Returns the display label for this conversion type.
     *
     * @return string
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    public function getSingularLabel(): string
    {
        return $this->singularLabel;
    }

    /**
     * @return string[]
     */
    public function getSupportedIncentives(): array
    {
        return $this->supportedIncentives;
    }

    /**
     * Check if this conversion type supports a specific incentive type
     *
     * @param string $incentiveTypeId
     * @return bool
     */
    public function supportsIncentive(string $incentiveTypeId): bool
    {
        return in_array($incentiveTypeId, $this->supportedIncentives, true);
    }
}
