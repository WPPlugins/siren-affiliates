<?php

namespace Siren\Distributions\Service\Handlers\Interceptors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Models\DistributorMetricType;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;
use Siren\Distributions\Service\Traits\WithDistributorEventValidations;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategyProviderService;

/**
 * Persists distributor metric-type configurations when a distributor is
 * created or updated via REST. Mirror of {@see \Siren\Incentives\Core\Handlers\Interceptors\SaveEngagementTypes}.
 *
 * Expected request shape (note: same `engagementTypes` param name the
 * distributor REST has historically used for this list; not renaming
 * here to avoid widening API breakage):
 *
 *   "engagementTypes": [
 *     {
 *       "type": "referredSiteVisit",
 *       "calculationType": "fixed",
 *       "calculationArgs": { "value": 10 }
 *     }
 *   ]
 *
 * Args stored in `wp_siren_configs` keyed `(type='distributorMetricTypeArg',
 * subtype=<distributorMetricType.id>, configKey=<argName>, value=<argValue>)`.
 *
 * Validation rejects: missing `calculationType`, unregistered calc id,
 * missing required args declared by the calc's `getRequiredArgs()`.
 *
 * @extends CanHandle<DistributorActionEvent>
 */
class SaveDistributorMetricTypes implements CanHandle
{
    use WithDistributorEventValidations;

    public function __construct(
        protected DistributorMetricTypeDatastore           $datastore,
        protected ConfigDatastore                          $configs,
        protected MetricCalculationStrategyProviderService $calculations,
        protected LoggerStrategy                           $logger
    ) {}

    /**
     * @throws RestException
     */
    public function handle(Event $event): void
    {
        if (!$this->isValidEvent($event)) {
            return;
        }

        /** @var DistributorActionEvent $event */
        $metricTypes = $event->getRequest()->getParam('engagementTypes');

        if ($metricTypes === null) {
            return;
        }

        if (!is_array($metricTypes)) {
            return;
        }

        $distributorId = $event->getDistributorId();

        try {
            $this->clearExistingRows($distributorId);

            foreach ($metricTypes as $entry) {
                if (!is_array($entry) || empty($entry['type']) || !is_string($entry['type'])) {
                    continue;
                }

                $type = $entry['type'];
                $calcType = $entry['calculationType'] ?? null;
                $args = $entry['calculationArgs'] ?? [];

                $this->validateCalculation($type, $calcType, is_array($args) ? $args : []);

                /** @var DistributorMetricType $row */
                $row = $this->datastore->create([
                    'distributorId' => $distributorId,
                    'metricType' => $type,
                    'calculationType' => $calcType,
                ]);

                $this->writeArgs($row->getId(), is_array($args) ? $args : []);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RestException("Something went wrong when saving metric types");
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    private function clearExistingRows(int $distributorId): void
    {
        $existing = $this->datastore->andWhere([
            ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
        ]);

        foreach ($existing as $row) {
            /** @var DistributorMetricType $row */
            $this->configs->deleteWhere([
                ['column' => 'type', 'operator' => '=', 'value' => 'distributorMetricTypeArg'],
                ['column' => 'subtype', 'operator' => '=', 'value' => (string) $row->getId()],
            ]);
        }

        $this->datastore->deleteWhere([
            ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
        ]);
    }

    /**
     * @throws RestException
     */
    private function validateCalculation(string $metricType, ?string $calcType, array $args): void
    {
        if ($calcType === null || $calcType === '') {
            throw new RestException(\esc_html(sprintf(
                "Metric type '%s' is missing 'calculationType'.",
                $metricType
            )));
        }

        $calc = $this->calculations->get($calcType);
        if ($calc === null) {
            throw new RestException(\esc_html(sprintf(
                "Metric type '%s' references unregistered calculationType '%s'.",
                $metricType,
                $calcType
            )));
        }

        foreach ($calc->getRequiredArgs() as $required) {
            if (!array_key_exists($required, $args)) {
                throw new RestException(\esc_html(sprintf(
                    "Metric type '%s' is missing required calculation arg '%s' for calculationType '%s'.",
                    $metricType,
                    $required,
                    $calcType
                )));
            }
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    private function writeArgs(int $distributorMetricTypeId, array $args): void
    {
        foreach ($args as $key => $value) {
            if (!is_string($key) || $key === '') {
                continue;
            }
            $this->configs->setConfig(
                'distributorMetricTypeArg',
                (string) $distributorMetricTypeId,
                $key,
                (string) $value
            );
        }
    }
}
