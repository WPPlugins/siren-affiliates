<?php

namespace Siren\EngineActivity\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * The two units of billable engine activity.
 *
 * Siren Cloud bills on engine activity — the engagements and metric
 * computations an org's programs generate each month. These constants are the
 * `activityType` vocabulary of the per-org activity counter; the billable
 * total for a month is the sum across both types.
 *
 * @see \Siren\EngineActivity\Core\Models\EngineActivityPeriod
 * @see \Siren\EngineActivity\Service\Services\EngineActivityUsageService
 */
class EngineActivityTypes
{
    use Enum;

    /** A reward credit tying a collaborator to a tracked touchpoint. */
    public const Engagement = 'engagement';

    /** A metric computation maintaining standings and totals. */
    public const Metric = 'metric';
}
