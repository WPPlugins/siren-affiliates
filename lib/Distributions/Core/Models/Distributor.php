<?php

namespace Siren\Distributions\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

class Distributor implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithModifiedDate;
    use WithCreatedDate;

    protected string $description;
    protected string $name;
    protected string $distributionResolver;
    protected string $status;
    protected string $units;
    protected string $distributionPoolResolver;

    public function __construct(
        int       $id,
        string    $name,
        string    $description,
        string    $distributionResolver,
        string    $distributionPoolResolver,
        string    $status,
        string    $units,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->name = $name;
        $this->description = $description;
        $this->distributionResolver = $distributionResolver;
        $this->status = $status;
        $this->units = $units;
        $this->distributionPoolResolver = $distributionPoolResolver;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    public function getDistributionPoolResolver(): string
    {
        return $this->distributionPoolResolver;
    }

    /**
     * Retrieves the unit type for this distributor's distributions.
     *
     * @return string The units descriptor (e.g., 'currency', 'points').
     */
    public function getUnits(): string
    {
        return $this->units;
    }

    public function getName()
    {
        return $this->name;
    }

    /**
     * Retrieves the class name of the distribution incentive resolver strategy used by this distributor.
     *
     * @return string The fully qualified class name of the resolver.
     */
    public function getDistributionResolver(): string
    {
        return $this->distributionResolver;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Retrieves the current status of this distributor.
     *
     * @return string The distributor status (e.g., 'active', 'inactive').
     */
    public function getStatus()
    {
        return $this->status;
    }
}
