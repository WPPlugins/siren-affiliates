<?php

namespace Siren\Utilities\Service\Policies;

use Siren\Utilities\Core\Interfaces\RepairAction;
use Siren\Utilities\Core\Interfaces\UtilitiesExposurePolicy;

/**
 * The default: every repair and every server detail.
 *
 * This is how the WordPress plugin has always behaved, because the site owner
 * runs the server. Siren Cloud binds its own policy over this one.
 *
 * @see \Siren\SaaS\Repairs\TenantUtilitiesExposure
 */
class FullUtilitiesExposure implements UtilitiesExposurePolicy
{
    public function allowsRepair(RepairAction $repair): bool
    {
        return true;
    }

    public function showsServerDetails(): bool
    {
        return true;
    }
}
