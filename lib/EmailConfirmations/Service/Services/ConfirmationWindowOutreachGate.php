<?php

namespace Siren\EmailConfirmations\Service\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EmailConfirmations\Core\Datastores\ConfirmationWindow\Interfaces\ConfirmationWindowDatastore;
use Siren\Organizations\Core\Interfaces\OrganizationOutreachGate;
use Siren\Organizations\Core\Interfaces\TenantContextProvider;

/**
 * The outreach gate from the founder's confirmation state: an organization
 * whose founder has an open confirmation window may not reach people or move
 * money. Once the address is confirmed the window closes and the gate opens.
 *
 * It asks the tenant context each time, so a worker that runs tasks for many
 * orgs answers for the org of the task it runs. With no org in context it
 * answers true. A failed read answers false, so an outage never lets an
 * unproven address through.
 */
class ConfirmationWindowOutreachGate implements OrganizationOutreachGate
{
    public function __construct(
        protected ConfirmationWindowDatastore $windows,
        protected TenantContextProvider $tenant,
        protected LoggerStrategy $logger
    ) {
    }

    public function canReachPeople(): bool
    {
        try {
            $orgId = $this->tenant->getOrgId();
        } catch (\Throwable $e) {
            return true;
        }

        try {
            return $this->windows->findForOrg($orgId) === null;
        } catch (\Throwable $e) {
            $this->logger->warning('Could not read whether the organization has confirmed its email, so it may not reach people for now: ' . $e->getMessage(), [
                'orgId' => $orgId,
            ]);

            return false;
        }
    }
}
