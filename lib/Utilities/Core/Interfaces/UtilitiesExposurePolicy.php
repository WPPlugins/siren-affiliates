<?php

namespace Siren\Utilities\Core\Interfaces;

/**
 * Decides what the Utilities screens and API show and allow on a platform.
 *
 * On WordPress the site owner runs the server, so every repair and every
 * server detail is theirs to see. On Siren Cloud an org admin shares the
 * server and the database with every other org. They may run only repairs
 * scoped to their own org, and they must not see how the server is set up.
 *
 * @see \Siren\Utilities\Service\Policies\FullUtilitiesExposure
 * @see \Siren\SaaS\Repairs\TenantUtilitiesExposure
 */
interface UtilitiesExposurePolicy
{
    /**
     * Whether the caller may see and run this repair.
     */
    public function allowsRepair(RepairAction $repair): bool;

    /**
     * Whether status and info may show server details: the PHP version, its
     * limits, the timezone and the code extensions loaded.
     */
    public function showsServerDetails(): bool;
}
