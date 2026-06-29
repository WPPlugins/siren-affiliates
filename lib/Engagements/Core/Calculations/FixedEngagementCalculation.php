<?php

namespace Siren\Engagements\Core\Calculations;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategy;
use Siren\Engagements\Core\Models\EngagementCalculationContext;
use Siren\Engagements\Core\Models\EngagementCalculationResult;
use Siren\Translations\Core\Services\TranslationService;

/**
 * The historical default: a single engagement for the triggering
 * collaborator at a configured fixed value.
 *
 * Args (stored in `wp_siren_configs` keyed
 * `(type='programEngagementTypeArg', subtype=<programEngagementTypeId>)`):
 *   - `value` — integer score awarded to the triggering collaborator
 */
class FixedEngagementCalculation implements EngagementCalculationStrategy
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
        return $this->translator->translate('Award a fixed number of points to the collaborator who triggered the engagement.');
    }

    public function getRequiredArgs(): array
    {
        return ['value'];
    }

    public function calculate(EngagementCalculationContext $context): array
    {
        try {
            $value = (int) $this->configs->getConfigValue(
                'programEngagementTypeArg',
                (string) $context->programEngagementTypeId,
                'value',
                0
            );
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return [new EngagementCalculationResult(
            $context->triggeringCollaborator->getId(),
            $value
        )];
    }
}
