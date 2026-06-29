<?php

namespace Siren\Metrics\Core\Calculations;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategy;
use Siren\Metrics\Core\Models\MetricCalculationContext;
use Siren\Metrics\Core\Models\MetricCalculationResult;
use Siren\Translations\Core\Services\TranslationService;

/**
 * Historical default for the metric side: a single metric for the
 * triggering collaborator at a configured fixed value.
 *
 * Args (stored in `wp_siren_configs` keyed
 * `(type='distributorMetricTypeArg', subtype=<distributorMetricTypeId>)`):
 *   - `value` — integer score awarded to the triggering collaborator
 */
class FixedMetricCalculation implements MetricCalculationStrategy
{
    public function __construct(
        protected ConfigDatastore     $configs,
        protected TranslationService  $translator,
        protected LoggerStrategy      $logger
    ) {}

    public static function getId(): string
    {
        return 'fixed';
    }

    public function getName(): string
    {
        return $this->translator->translate('Fixed Points');
    }

    public function getDescription(): string
    {
        return $this->translator->translate('Award a fixed number of points to the collaborator who triggered the metric.');
    }

    public function getRequiredArgs(): array
    {
        return ['value'];
    }

    public function calculate(MetricCalculationContext $context): array
    {
        try {
            $value = (int) $this->configs->getConfigValue(
                'distributorMetricTypeArg',
                (string) $context->distributorMetricTypeId,
                'value',
                0
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return [new MetricCalculationResult(
            $context->triggeringCollaborator->getId(),
            $value
        )];
    }
}
