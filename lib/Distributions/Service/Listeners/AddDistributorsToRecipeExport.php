<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Core\Models\DistributorMetricType;
use Siren\Recipes\Core\Events\RecipeExportRequested;

/**
 * Contributes the `distributors` stanza to a recipe export.
 *
 * @implements CanHandle<RecipeExportRequested>
 */
class AddDistributorsToRecipeExport implements CanHandle
{
    public function __construct(
        protected DistributorDatastore $distributors,
        protected DistributorMetricTypeDatastore $metricTypes,
        protected ConfigDatastore $configs,
        protected LoggerStrategy $logger,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeExportRequested || !$event->wants('distributors')) {
            return;
        }

        try {
            if ($event->sizesOnly) {
                $event->setSize('distributors', (int) $this->distributors->countAndWhere([]));
                return;
            }

            /** @var list<Distributor> $records */
            $records = $this->distributors->where([]);
            $out = [];
            foreach ($records as $distributor) {
                $entry = [
                    'name' => (string) $distributor->getName(),
                    'description' => $distributor->getDescription(),
                    'distributionResolver' => $distributor->getDistributionResolver(),
                    'distributionPoolResolver' => $distributor->getDistributionPoolResolver(),
                    'status' => (string) $distributor->getStatus(),
                    'units' => $distributor->getUnits(),
                ];

                $metricEntries = $this->exportMetricTypes($distributor->getId());
                if ($metricEntries !== []) {
                    $entry['engagementTypes'] = $metricEntries;
                }

                $out['distributor_' . $distributor->getId()] = $entry;
            }
            if ($out !== []) {
                $event->addStanza('distributors', $out);
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @return list<array{type: string, value?: int, calculationType?: string, args?: array<string, mixed>}>
     */
    protected function exportMetricTypes(int $distributorId): array
    {
        $entries = [];
        try {
            /** @var list<DistributorMetricType> $rows */
            $rows = $this->metricTypes->where([
                ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
            ]);
            foreach ($rows as $row) {
                $entry = ['type' => $row->getMetricType()];
                $calcType = $row->getCalculationType();

                $args = $this->loadConfigArgs('distributorMetricTypeArg', $row->getId());

                if ($calcType === 'fixed' || $calcType === '') {
                    if (isset($args['value']) && is_numeric($args['value'])) {
                        $entry['value'] = (int) $args['value'];
                    }
                } else {
                    $entry['calculationType'] = $calcType;
                    if ($args !== []) {
                        $entry['args'] = $args;
                    }
                }

                $entries[] = $entry;
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    protected function loadConfigArgs(string $type, int $rowId): array
    {
        $args = [];
        try {
            $rows = $this->configs->where([
                ['column' => 'type', 'operator' => '=', 'value' => $type],
                ['column' => 'subtype', 'operator' => '=', 'value' => (string) $rowId],
            ]);
            foreach ($rows as $config) {
                $args[$config->getKey()] = $config->getValue();
            }
        } catch (\Exception $e) {
            $this->logger->logException($e);
        }
        return $args;
    }
}
