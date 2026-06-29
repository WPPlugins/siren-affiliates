<?php

namespace Siren\Reporting\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Represents a pre-aggregated activity count for a specific time period.
 *
 * This model stores engagement counts grouped by collaborator, activity type,
 * and time period (day or month), enabling fast activity chart queries.
 */
final class CollaboratorActivityPeriod implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithModifiedDate;

    protected int $collaboratorId;
    protected string $activityType;
    protected string $periodType;
    protected string $periodValue;
    protected int $count;

    public function __construct(
        int       $id,
        int       $collaboratorId,
        string    $activityType,
        string    $periodType,
        string    $periodValue,
        int       $count,
        ?DateTime $modifiedDate = null
    )
    {
        $this->id = $id;
        $this->collaboratorId = $collaboratorId;
        $this->activityType = $activityType;
        $this->periodType = $periodType;
        $this->periodValue = $periodValue;
        $this->count = $count;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
    }

    /**
     * Get the collaborator ID.
     *
     * @return int
     */
    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * Get the activity type (e.g., 'site_visit', 'coupon_use').
     *
     * @return string
     */
    public function getActivityType(): string
    {
        return $this->activityType;
    }

    /**
     * Get the period type ('day' or 'month').
     *
     * @return string
     */
    public function getPeriodType(): string
    {
        return $this->periodType;
    }

    /**
     * Get the period value (e.g., '2026-02-04' for day, '2026-02' for month).
     *
     * @return string
     */
    public function getPeriodValue(): string
    {
        return $this->periodValue;
    }

    /**
     * Get the count of engagements for this period.
     *
     * @return int
     */
    public function getCount(): int
    {
        return $this->count;
    }
}
