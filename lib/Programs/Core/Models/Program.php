<?php

namespace Siren\Programs\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

//TODO: PROGRAM, PROGRAM ENGAGEMENT, DISTRIBUTOR, AND PROGRAM GROUP TYPE SHOULD PROBABLY BE IN INCENTIVE.
// THEY AREN'T THERE RIGHT NOW BECAUSE I HAVEN'T FIGURED OUT A GOOD WAY TO MAKE THE JUNCTION
// DATASTORE MAKE SENSE WHEN THEY'RE IN TWO SEPARATE DATASTORES.
class Program implements DataModel, HasSingleIntIdentity
{
    /**
     * The longest values these fields can store. The database storage sizes
     * its columns from these, and the REST routes validate against them, so
     * the two cannot drift apart.
     */
    public const NAME_LENGTH = 255;
    public const DESCRIPTION_LENGTH = 255;

    use WithSingleIntIdentity;
    use WithModifiedDate;
    use WithCreatedDate;

    protected string $description;
    protected string $incentiveType;
    protected string $name;
    protected string $incentiveResolverType;
    protected string $status;
    protected string $units;

    public function __construct(
        int       $id,
        string    $name,
        string    $description,
        string    $incentiveType,
        string    $incentiveResolverType,
        string    $status,
        string    $units,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->name = $name;
        $this->description = $description;
        $this->incentiveType = $incentiveType;
        $this->incentiveResolverType = $incentiveResolverType;
        $this->status = $status;
        $this->units = $units;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    /**
     * Returns the unit label for this program's rewards.
     *
     * This defines what unit type is used when awarding incentives (e.g., "points", "dollars", "credits").
     *
     * @return string The unit label for this program.
     */
    public function getUnits(): string
    {
        return $this->units;
    }

    /**
     * Returns the name of this program.
     *
     * @return string
     */
    public function getName()
    {
        return $this->name;
    }

    /**
     * Returns the incentive type identifier for this program.
     *
     * @return string
     */
    public function getIncentiveType(): string
    {
        return $this->incentiveType;
    }

    /**
     * Returns the incentive resolver type identifier for this program.
     *
     * @return string
     */
    public function getIncentiveResolverType(): string
    {
        return $this->incentiveResolverType;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * Returns the current status of this program.
     *
     * @return string
     */
    public function getStatus()
    {
        return $this->status;
    }
}