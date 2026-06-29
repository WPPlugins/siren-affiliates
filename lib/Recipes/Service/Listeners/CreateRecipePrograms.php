<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Models\Builder\ProgramBuilder;
use Siren\Programs\Service\Services\ProgramSetupService;
use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Handler that creates programs from a recipe payload.
 *
 * Listens for RecipeApplyRequested events and creates each program defined
 * in the recipe payload, configuring engagement types, transaction compilers,
 * and calculation-type-specific arguments.
 *
 * @implements CanHandle<RecipeApplyRequested>
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 * @see \Siren\Programs\Service\Services\ProgramSetupService
 */
class CreateRecipePrograms implements CanHandle
{
    protected ProgramDatastore $programDatastore;
    protected ProgramSetupService $programSetupService;
    protected ProgramEngagementTypeDatastore $engagementTypeDatastore;
    protected ConfigDatastore $configs;
    protected LoggerStrategy $logger;

    public function __construct(
        ProgramDatastore               $programDatastore,
        ProgramSetupService            $programSetupService,
        ProgramEngagementTypeDatastore $engagementTypeDatastore,
        ConfigDatastore                $configs,
        LoggerStrategy                 $logger
    ) {
        $this->programDatastore = $programDatastore;
        $this->programSetupService = $programSetupService;
        $this->engagementTypeDatastore = $engagementTypeDatastore;
        $this->configs = $configs;
        $this->logger = $logger;
    }

    /**
     * Handle the RecipeApplyRequested event by creating programs.
     *
     * Iterates over the recipe payload's program definitions, creates each program
     * in the datastore, then configures engagement types and transaction compilers.
     * Each created program is added to the event for downstream handlers to reference.
     *
     * @param Event $event The RecipeApplyRequested event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof RecipeApplyRequested) {
            return;
        }

        if (!$event->isInBatch('programs')) {
            return;
        }

        $payload = $event->getPayload();

        foreach ($payload->getPrograms() as $key => $programData) {
            try {
                $incentiveType = Arr::get($programData, 'incentiveType', '');

                $builder = new ProgramBuilder();
                $builder->setName(Arr::get($programData, 'name', ''))
                    ->setDescription(Arr::get($programData, 'description', ''))
                    ->setIncentiveType($incentiveType)
                    ->setIncentiveResolverType(Arr::get($programData, 'incentiveResolverType', ''))
                    ->setStatus(Arr::get($programData, 'status', 'active'))
                    ->setUnits(Arr::get($programData, 'units', 'currency'));

                $program = $this->programDatastore->create($builder->build());

                $transactionCompilers = Arr::get($programData, 'transactionCompilers', null);
                $incentiveAmount = $this->extractIncentiveAmount($incentiveType, $programData);

                if ($incentiveAmount !== null) {
                    $this->programSetupService->setupIncentiveConfig($program, $incentiveAmount);
                }

                if ($transactionCompilers !== null) {
                    $this->programSetupService->setupTransactionCompilers($program, $transactionCompilers);
                }

                $this->applyEngagementTypes($program->getId(), $programData);

                $event->addCreatedProgram($key, $program);
                $event->reportProgress('programs', 1);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Creates ProgramEngagementType rows from the recipe, supporting custom
     * calculationType and per-entry args. Falls back to 'fixed' calculation
     * with a 'value' arg when calculationType is omitted.
     *
     * @param array<mixed> $programData
     * @see \Siren\Programs\Service\Services\ProgramSetupService::setupEngagementTypes
     */
    protected function applyEngagementTypes(int $programId, array $programData): void
    {
        $engagementTypes = Arr::get($programData, 'engagementTypes', null);
        if (!is_array($engagementTypes) || $engagementTypes === []) {
            return;
        }

        try {
            $this->engagementTypeDatastore->deleteWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }

        foreach ($engagementTypes as $entry) {
            if (!is_array($entry) || !isset($entry['type']) || !is_string($entry['type']) || $entry['type'] === '') {
                continue;
            }

            $calculationType = isset($entry['calculationType']) && is_string($entry['calculationType'])
                ? $entry['calculationType']
                : 'fixed';

            try {
                /** @var \Siren\Programs\Core\Models\ProgramEngagementType $row */
                $row = $this->engagementTypeDatastore->create([
                    'programId' => $programId,
                    'engagementType' => $entry['type'],
                    'calculationType' => $calculationType,
                ]);

                $this->writeEngagementTypeArgs($row->getId(), $entry, $calculationType);
            } catch (\Exception $e) {
                $this->logger->logException($e);
            }
        }
    }

    /**
     * Writes calculation args for a ProgramEngagementType row. For 'fixed'
     * types, writes the 'value' arg. For other types (e.g. cascade), writes
     * all entries from the recipe's 'args' object.
     *
     * @param array<mixed> $entry
     */
    protected function writeEngagementTypeArgs(int $rowId, array $entry, string $calculationType): void
    {
        $subtype = (string) $rowId;

        if ($calculationType === 'fixed') {
            $value = isset($entry['value']) && is_numeric($entry['value'])
                ? (int) $entry['value']
                : 100;
            $this->configs->setConfig('programEngagementTypeArg', $subtype, 'value', (string) $value);
            return;
        }

        $args = $entry['args'] ?? null;
        if (!is_array($args)) {
            return;
        }

        foreach ($args as $argKey => $argValue) {
            if (!is_string($argKey) || $argKey === '' || !is_scalar($argValue)) {
                continue;
            }
            $this->configs->setConfig('programEngagementTypeArg', $subtype, $argKey, (string) $argValue);
        }
    }

    /**
     * Extract the scalar incentive amount from the recipe's incentiveArgs
     * based on the incentiveType. Returns null when the args don't carry
     * the key the type expects.
     *
     * Mirrors ProgramSetupService::setupIncentiveConfig's key mapping.
     *
     * @param array<mixed> $programData
     */
    protected function extractIncentiveAmount(string $incentiveType, array $programData): ?int
    {
        $args = Arr::get($programData, 'incentiveArgs', null);
        if (!is_array($args)) {
            return null;
        }

        $key = match ($incentiveType) {
            'saleTransactionPercentage', 'leadPercentageOfValue' => 'transactionPercent',
            'saleFixedPerTransaction' => 'payoutPerTransaction',
            'saleFixedPerProduct' => 'payoutPerProduct',
            'leadFixedPerConversion' => 'payoutPerConversion',
            'leadFixed' => 'payoutPerLead',
            default => null,
        };

        if ($key === null || !array_key_exists($key, $args) || !is_numeric($args[$key])) {
            return null;
        }

        return (int) $args[$key];
    }
}
