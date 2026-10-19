<?php

namespace Siren\Memberships\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Memberships\Service\Datastores\Membership\MembershipsTable;
use Siren\Memberships\Service\Datastores\MembershipProperty\MembershipPropertiesTable;
use Siren\Memberships\Service\Datastores\OrgInvite\OrgInvitesTable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            MembershipsTable::class,
            MembershipPropertiesTable::class,
            OrgInvitesTable::class,
        ];
    }
}
