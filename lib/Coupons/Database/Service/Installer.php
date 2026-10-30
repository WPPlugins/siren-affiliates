<?php

namespace Siren\Coupons\Database\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Coupons\Database\Service\Datastores\Coupon\CouponsTable;
use Siren\Coupons\Database\Service\Datastores\CouponIdentity\CouponIdentitiesTable;
use Siren\Coupons\Database\Service\Datastores\CouponMergeSuggestion\CouponMergeSuggestionsTable;
use Siren\Coupons\Database\Service\Datastores\CouponUse\CouponUsesTable;

/**
 * Creates the coupon tables on a new install, and on Siren Cloud, which
 * reads its table list from the installers and syncs their columns on every
 * boot. Existing WordPress installs get them from
 * {@see UpgradeRoutines\CreateCouponTables}.
 */
class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    /**
     * The tables, in the order they are created.
     */
    public const TABLES = [
        CouponsTable::class,
        CouponIdentitiesTable::class,
        CouponUsesTable::class,
        CouponMergeSuggestionsTable::class,
    ];

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return self::TABLES;
    }
}
