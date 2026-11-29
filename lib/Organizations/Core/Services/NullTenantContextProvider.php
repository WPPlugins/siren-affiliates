<?php

namespace Siren\Organizations\Core\Services;

use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * The tenant context of a platform with one site, such as WordPress: its one
 * tenant is org 0 and there is nothing to switch to or clear.
 *
 * @see \Siren\Organizations\Service\Providers\NullTenantColumnProvider
 */
class NullTenantContextProvider implements TenantContextProvider
{
    /** @inheritDoc */
    public function getOrgId(): int
    {
        return 0;
    }

    /** @inheritDoc */
    public function setOrgId(int $orgId): void
    {
        // One tenant, so there is nothing to switch.
    }

    /** @inheritDoc */
    public function clearOrgId(): void
    {
        // One tenant, so there is nothing to clear.
    }
}
