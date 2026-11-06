<?php

namespace Siren\FeatureFlagDefaults\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\FeatureFlagDefaults\Core\Services\NewOrgFeatureFlags;
use Siren\Organizations\Core\Events\OrgCreated;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * Gives every new org the flags the platform turns on for new orgs, however
 * the org was made: self-serve signup, a purchase or the command line.
 *
 * Signup has already written them before it signed the founder in, since
 * the flags decide that session, so here they are written again and nothing
 * changes. Points the tenant context at the new org for the write, and back
 * where it was after.
 *
 * @implements CanHandle<OrgCreated>
 */
class ApplyNewOrgFeatureFlags implements CanHandle
{
    public function __construct(
        protected NewOrgFeatureFlags $flags,
        protected TenantContextProvider $tenant
    ) {
    }

    /** @param OrgCreated $event */
    public function handle(Event $event): void
    {
        try {
            $previous = $this->tenant->getOrgId();
        } catch (\Throwable $e) {
            $previous = null;
        }

        $this->tenant->setOrgId($event->getOrg()->getId());

        try {
            $this->flags->applyToCurrentOrg();
        } finally {
            if ($previous !== null) {
                $this->tenant->setOrgId($previous);
            }
        }
    }
}
