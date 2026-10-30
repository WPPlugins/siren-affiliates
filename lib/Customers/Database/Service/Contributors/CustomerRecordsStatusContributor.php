<?php

namespace Siren\Customers\Database\Service\Contributors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Customers\Database\Service\UpgradeRoutines\ImportCustomerMappings;
use Siren\Customers\Service\Services\CustomerParityReport;
use Siren\Translations\Core\Services\TranslationService;
use Siren\Utilities\Core\Interfaces\StatusContributor;

/**
 * The Tools page's check that the older customer rows and Siren's customer
 * records say the same: the lifetime links and store ids compared, what the
 * upgrade brought over, and the opportunities with a gap. It shows counts
 * and opportunity ids only.
 *
 * @phpstan-import-type StatusRow from StatusContributor
 */
class CustomerRecordsStatusContributor implements StatusContributor
{
    public function __construct(
        protected CustomerParityReport $parity,
        protected ConfigDatastore $configs,
        protected TranslationService $translator,
    ) {
    }

    public function getKey(): string
    {
        return 'customer-records';
    }

    public function getLabel(): string
    {
        return $this->translator->translate('Customer records');
    }

    /**
     * @return list<StatusRow>
     */
    public function getRows(): array
    {
        try {
            $report = $this->parity->report()->toArray();
        } catch (DatastoreErrorException $e) {
            return [['label' => $this->translator->translate('Customer records'), 'value' => $this->translator->translate('Could not be read'), 'status' => 'error', 'detail' => $e->getMessage()]];
        }

        $rows = [
            [
                'label' => $this->translator->translate('Lifetime links'),
                'value' => sprintf($this->translator->translate('%1$d links, %2$d without a matching customer link'), $report['bindings'], $report['bindingsMissing']),
                'status' => $report['bindingsMissing'] === 0 ? 'ok' : 'warn',
            ],
            [
                'label' => $this->translator->translate('Customer store ids'),
                'value' => sprintf($this->translator->translate('%1$d ids, %2$d without a matching customer'), $report['storeIds'], $report['storeIdsMissing']),
                'status' => $report['storeIdsMissing'] === 0 ? 'ok' : 'warn',
            ],
        ];

        $imported = json_decode((string) $this->configs->getConfigValue(ImportCustomerMappings::COUNTS_TYPE, ImportCustomerMappings::COUNTS_SUBTYPE, ImportCustomerMappings::COUNTS_KEY, ''), true);

        if (is_array($imported)) {
            $rows[] = [
                'label' => $this->translator->translate('Upgrade import'),
                'value' => sprintf($this->translator->translate('%1$d customers, %2$d store ids and %3$d links brought over'), (int) ($imported['opportunities'] ?? 0), (int) ($imported['storeIds'] ?? 0), (int) ($imported['links'] ?? 0)),
                'status' => 'info',
            ];
        }

        if ($report['opportunityIds'] !== []) {
            $rows[] = [
                'label' => $this->translator->translate('Customers to check'),
                'value' => (string) count($report['opportunityIds']),
                'status' => 'warn',
                'detail' => implode(', ', array_slice($report['opportunityIds'], 0, 20)),
            ];
        }

        return $rows;
    }
}
