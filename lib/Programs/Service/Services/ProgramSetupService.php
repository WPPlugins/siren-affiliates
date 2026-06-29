<?php

namespace Siren\Programs\Service\Services;

use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramEngagementType;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;

/**
 * Service to handle program setup and configuration after creation/update.
 *
 * This service consolidates the logic for setting up:
 * - Incentive configurations (amount, percentage, conversion types)
 * - Engagement types (how collaborators can be attributed)
 * - Transaction compilers (what to include in commission calculations)
 *
 * @see ProgramGenerator Uses this service for test data generation
 * @see UpdateProgram Uses this service for program creation/updates via UI
 */
class ProgramSetupService
{
    protected IncentiveConfigDatastore $incentiveConfigDatastore;
    protected ProgramEngagementTypeDatastore $engagementTypeDatastore;
    protected ProgramTransactionCompilerDatastore $transactionCompilerDatastore;
    protected ConfigDatastore $configDatastore;

    public function __construct(
        IncentiveConfigDatastore $incentiveConfigDatastore,
        ProgramEngagementTypeDatastore $engagementTypeDatastore,
        ProgramTransactionCompilerDatastore $transactionCompilerDatastore,
        ConfigDatastore $configDatastore
    ) {
        $this->incentiveConfigDatastore = $incentiveConfigDatastore;
        $this->engagementTypeDatastore = $engagementTypeDatastore;
        $this->transactionCompilerDatastore = $transactionCompilerDatastore;
        $this->configDatastore = $configDatastore;
    }

    /**
     * Set up incentive configuration for a program.
     *
     * Configures the appropriate config key based on the program's incentive type.
     * Also sets the active conversion types for the program.
     *
     * @param Program $program The program to configure
     * @param int $amount The incentive amount (percentage or fixed amount in cents). Required.
     * @return void
     * @throws \InvalidArgumentException If no amount is provided
     */
    public function setupIncentiveConfig(Program $program, int $amount): void
    {
        $incentiveType = $program->getIncentiveType();

        // Map incentive type to the conversion types it supports
        $conversionTypeMap = [
            'saleFixedPerTransaction' => ['sale', 'renewal'],
            'saleTransactionPercentage' => ['sale', 'renewal'],
            'saleFixedPerProduct' => ['sale', 'renewal'],
            'leadFixedPerConversion' => ['lead'],
            'leadFixed' => ['lead'],
            'leadPercentageOfValue' => ['lead'],
        ];

        $conversionTypes = $conversionTypeMap[$incentiveType] ?? ['sale'];

        // Store active conversion types
        $this->incentiveConfigDatastore->setConfig(
            $program->getId(),
            'activeConversionTypes',
            json_encode($conversionTypes)
        );

        // Determine the config key for this incentive type
        $configKey = match($incentiveType) {
            'saleTransactionPercentage', 'leadPercentageOfValue' => 'transactionPercent',
            'saleFixedPerTransaction' => 'payoutPerTransaction',
            'saleFixedPerProduct' => 'payoutPerProduct',
            'leadFixedPerConversion' => 'payoutPerConversion',
            'leadFixed' => 'payoutPerLead',
            default => 'amount'
        };

        $this->incentiveConfigDatastore->setConfig(
            $program->getId(),
            $configKey,
            (string)$amount
        );
    }

    /**
     * Set engagement tracking events for a program.
     *
     * Deletes existing engagement types and creates new ones based on the provided list.
     * These define how collaborators can be attributed to the program.
     *
     * @param Program $program The program to configure
     * @param array $engagementTypes Array of engagement type strings (e.g., ['referredSiteVisit', 'manual'])
     *                               OR associative array with type => value pairs (e.g., ['referredSiteVisit' => 100.0, 'manual' => 50.0])
     * @param float $defaultEngagementValue Default score/value when not specified per type (default: 100.0)
     * @return void
     */
    public function setupEngagementTypes(Program $program, array $engagementTypes, float $defaultEngagementValue = 100.0): void
    {
        // Delete existing engagement types for this program
        $this->engagementTypeDatastore->deleteWhere([
            ['column' => 'programId', 'operator' => '=', 'value' => $program->getId()]
        ]);

        // Create new engagement types. Each row defaults to the `fixed`
        // calculation strategy with its `value` arg written into the
        // configs table (the only first-party calc that ships today).
        foreach ($engagementTypes as $key => $value) {
            $type = is_numeric($key) ? $value : $key;
            $argValue = is_numeric($key) ? $defaultEngagementValue : (float)$value;

            try {
                /** @var ProgramEngagementType $row */
                $row = $this->engagementTypeDatastore->create([
                    'programId' => $program->getId(),
                    'engagementType' => $type,
                    'calculationType' => 'fixed',
                ]);
                $this->configDatastore->setConfig(
                    'programEngagementTypeArg',
                    (string) $row->getId(),
                    'value',
                    (string) $argValue
                );
            } catch (\Exception $e) {
                // Duplicate entry, skip
            }
        }
    }

    /**
     * Set transaction compilers for a program.
     *
     * Deletes existing transaction compilers and creates new ones based on the provided list.
     * These define which transaction line items are included when calculating incentives.
     *
     * @param Program $program The program to configure
     * @param array $compilers Array of compiler strings (e.g., ['includeLineItems', 'includeDiscounts'])
     * @return void
     */
    public function setupTransactionCompilers(Program $program, array $compilers): void
    {
        // Delete existing compilers for this program
        $this->transactionCompilerDatastore->deleteWhere([
            ['column' => 'programId', 'operator' => '=', 'value' => $program->getId()]
        ]);

        // Create new compilers
        foreach ($compilers as $compiler) {
            try {
                $this->transactionCompilerDatastore->create([
                    'programId' => $program->getId(),
                    'transactionCompiler' => $compiler,
                ]);
            } catch (\Exception $e) {
                // Duplicate entry, skip
            }
        }
    }

    /**
     * Complete program setup with all configurations.
     *
     * Convenience method that sets up incentive config, engagement types, and
     * transaction compilers. Intended for simple use cases (test generation,
     * recipe import) where basic compiler lists suffice.
     *
     * @param Program $program The program to configure
     * @param array|null $engagementTypes Optional engagement types. If null, uses defaults.
     * @param array|null $transactionCompilers Optional transaction compilers. If null, uses defaults.
     * @param int|null $incentiveAmount The incentive amount (percentage or fixed amount in cents). Required.
     * @return void
     * @throws \InvalidArgumentException If no incentive amount is provided
     */
    public function setupProgram(
        Program $program,
        ?array $engagementTypes = null,
        ?array $transactionCompilers = null,
        ?int $incentiveAmount = null
    ): void {
        if ($incentiveAmount === null) {
            throw new \InvalidArgumentException('Incentive amount is required and must be explicitly specified.');
        }

        // Setup incentive configuration
        $this->setupIncentiveConfig($program, $incentiveAmount);

        // Setup engagement types with sensible defaults
        if ($engagementTypes !== null) {
            $this->setupEngagementTypes($program, $engagementTypes);
        } else {
            // Default: allow both referred visits and manual attribution
            $this->setupEngagementTypes($program, ['referredSiteVisit', 'manual']);
        }

        // Setup transaction compilers with sensible defaults
        if ($transactionCompilers !== null) {
            $this->setupTransactionCompilers($program, $transactionCompilers);
        } else {
            // Default: include line items and discounts
            $this->setupTransactionCompilers($program, ['includeLineItems', 'includeDiscounts']);
        }
    }

}
