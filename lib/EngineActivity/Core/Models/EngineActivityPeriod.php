<?php

namespace Siren\EngineActivity\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\EngineActivity\Core\Enums\EngineActivityTypes;

/**
 * A pre-aggregated engine-activity count for one org, activity type, and month.
 *
 * One row per (org, activityType, periodValue) — the org dimension comes from
 * the tenancy layer, not this model. The row's count is a billing input (Cloud
 * bills overage per engagement past the plan allowance), so it is maintained
 * by O(1) delta updates at the moment activity happens and can always be
 * recounted from the engagements/metrics source tables for audit.
 *
 * @see EngineActivityTypes
 * @see \Siren\EngineActivity\Service\Services\EngineActivityRecorderService
 */
final class EngineActivityPeriod implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithModifiedDate;

    protected string $activityType;
    protected string $periodValue;
    protected int $count;

    public function __construct(
        int       $id,
        string    $activityType,
        string    $periodValue,
        int       $count,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->activityType = $activityType;
        $this->periodValue = $periodValue;
        $this->count = $count;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
    }

    /**
     * Gets the activity type ({@see EngineActivityTypes}).
     */
    public function getActivityType(): string
    {
        return $this->activityType;
    }

    /**
     * Gets the month this row aggregates, as 'Y-m' (e.g. '2026-07').
     */
    public function getPeriodValue(): string
    {
        return $this->periodValue;
    }

    /**
     * Gets the number of activity units recorded in this period.
     */
    public function getCount(): int
    {
        return $this->count;
    }
}
