<?php

namespace Siren\Coupons\Database\Service\Contributors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Coupons\Service\Services\CouponParityReport;
use Siren\Utilities\Core\Interfaces\StatusContributor;

/**
 * The Tools page's check that every coupon code reached Siren's coupon
 * records: the codes in each scope, the records in each scope, what the
 * upgrade brought over, and any code whose record is missing or credits
 * someone else.
 *
 * @phpstan-import-type StatusRow from StatusContributor
 */
class CouponRecordsStatusContributor implements StatusContributor
{
    public function __construct(
        protected CouponParityReport $parity,
        protected ConfigDatastore $configs
    ) {
    }

    public function getKey(): string
    {
        return 'coupon-records';
    }

    public function getLabel(): string
    {
        return 'Coupon records';
    }

    /**
     * @return list<StatusRow>
     */
    public function getRows(): array
    {
        try {
            $report = $this->parity->report();
        } catch (DatastoreErrorException $e) {
            return [['label' => 'Coupon records', 'value' => 'Could not be read', 'status' => 'error', 'detail' => $e->getMessage()]];
        }

        $rows = [];
        foreach ($report['aliases'] as $scope => $count) {
            $rows[] = [
                'label' => 'Coupon codes for ' . $scope,
                'value' => sprintf('%d codes, %d records', $count, $report['identities'][$scope] ?? 0),
                'status' => 'info',
            ];
        }

        $imported = json_decode((string) $this->configs->getConfigValue('coupons', 'aliasImport', 'counts', ''), true);
        if (is_array($imported)) {
            $rows[] = [
                'label' => 'Upgrade import',
                'value' => sprintf('%d of %d codes brought over', (int) ($imported['imported'] ?? 0), (int) ($imported['aliases'] ?? 0)),
                'status' => 'info',
            ];
        }

        $mismatches = $report['mismatches'];
        $rows[] = [
            'label' => 'Codes without a matching record',
            'value' => (string) count($mismatches),
            'status' => $mismatches === [] ? 'ok' : 'warn',
            'detail' => $mismatches === [] ? null : implode(', ', array_map(fn (array $row) => $row['code'] . ' (' . $row['type'] . ')', array_slice($mismatches, 0, 10))),
        ];

        return $rows;
    }
}
