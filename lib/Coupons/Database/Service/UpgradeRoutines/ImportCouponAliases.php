<?php

namespace Siren\Coupons\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Coupons\Service\Services\CouponAliasImport;

/**
 * Brings the coupon codes this install already holds over to its coupon
 * records, after {@see CreateCouponTables} made the tables. See
 * {@see CouponAliasImport}: each alias keeps its exact meaning, nothing is
 * merged, the alias rows stay, and running it again changes nothing.
 *
 * It stores what it brought over, for the parity check on the Tools page.
 */
class ImportCouponAliases implements UpgradeRoutine
{
    public function __construct(
        protected CouponAliasImport $import,
        protected ConfigDatastore $configs
    ) {
    }

    /**
     * The release that ships the coupon tables, as {@see CreateCouponTables}.
     */
    public static function getTargetVersion(): string
    {
        return '3.6.263';
    }

    public function up(): void
    {
        $counts = $this->import->run();

        $this->configs->setConfig('coupons', 'aliasImport', 'counts', (string) json_encode($counts + ['at' => time()]));
    }
}
