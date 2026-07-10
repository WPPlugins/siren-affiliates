<?php

namespace Siren\Recipes\Service\Services;

use Siren\Vendor\PHPNomad\JsonSchema\Exceptions\ValidationError;
use Siren\Vendor\PHPNomad\JsonSchema\Interfaces\JsonSchemaValidatorStrategy;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolverStorageService;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategyProvider;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider;

/**
 * Validates a recipe array.
 *
 * Structural checks (required fields, types, enums, refs) are delegated to
 * recipe.schema.json via the JsonSchemaValidatorStrategy abstraction.
 * Registry-membership checks that can't be expressed in static JSON Schema —
 * verifying incentive types, engagement triggers, currencies, distribution
 * resolvers, transaction compilers, sorters, and cross-references against
 * Siren's live registries — run in PHP after the schema pass and accumulate
 * errors into the same flat {path, message} array.
 *
 * @see \Siren\Recipes\Service\Middleware\RecipeValidationMiddleware
 * @see \Siren\Recipes\Service\Rest\ApplyRecipe
 */
class RecipeSchemaValidator
{
    /**
     * Known valid transaction compiler identifiers.
     *
     * Hardcoded from RegisterCoreTransactionDetailFilters until a registry
     * is available for injection.
     *
     * @see \Siren\Incentives\Core\Handlers\RegisterCoreTransactionDetailFilters
     */
    protected const VALID_TRANSACTION_COMPILERS = [
        'includeLineItems',
        'includeDiscounts',
        'includeFees',
        'includeShipping',
        'includeTaxes',
    ];

    /**
     * Known valid program group sorter identifiers.
     *
     * Hardcoded until GroupSorterStorageService is wired for injection here.
     */
    protected const VALID_SORTERS = [
        'newestBindingWins',
        'oldestBindingWins',
    ];

    protected string $schemaPath;

    public function __construct(
        protected JsonSchemaValidatorStrategy $jsonSchemaValidator,
        protected IncentiveStorageService $incentiveStorage,
        protected IncentiveResolverStorageService $incentiveResolverStorage,
        protected EngagementTriggerStrategyProviderService $engagementTriggerProvider,
        protected CurrencyProviderService $currencyProvider,
        protected DistributionIncentiveResolverStorageService $distributionResolverStorage,
        protected PostConversionActionStrategyProvider $postConversionActionProvider,
        protected PostAllocationActionStrategyProvider $postAllocationActionProvider,
    ) {
        $this->schemaPath = dirname(__DIR__, 2) . '/Core/recipe.schema.json';
    }

    /**
     * Kinds used on MISSING_CAPABILITY errors so API consumers can group or
     * translate them without parsing the developer message.
     */
    private const KIND_ENGAGEMENT = 'engagementType';
    private const KIND_INCENTIVE = 'incentiveType';
    private const KIND_INCENTIVE_RESOLVER = 'incentiveResolverType';
    private const KIND_DISTRIBUTION_RESOLVER = 'distributionResolver';
    private const KIND_TRANSACTION_COMPILER = 'transactionCompiler';
    private const KIND_CURRENCY = 'units';
    private const KIND_SORTER = 'sorter';
    private const KIND_POST_CONVERSION_ACTION = 'postConversionAction';
    private const KIND_POST_ALLOCATION_ACTION = 'postAllocationAction';

    /**
     * Kinds whose allowed set is contributed by extensions. Unknown ids for
     * these surface as MISSING_CAPABILITY so the user learns that an extension
     * is probably missing, rather than seeing a raw enum-mismatch message.
     */
    private const EXTENSION_CONTRIBUTED_KINDS = [
        self::KIND_ENGAGEMENT,
        self::KIND_INCENTIVE,
        self::KIND_INCENTIVE_RESOLVER,
        self::KIND_DISTRIBUTION_RESOLVER,
        self::KIND_POST_CONVERSION_ACTION,
        self::KIND_POST_ALLOCATION_ACTION,
    ];

    /**
     * Human-readable descriptor of the kind, used in humanMessage. Plural
     * "things like X" form reads better than a bare noun.
     */
    private const KIND_DESCRIPTIONS = [
        self::KIND_ENGAGEMENT => 'engagement trigger',
        self::KIND_INCENTIVE => 'incentive type',
        self::KIND_INCENTIVE_RESOLVER => 'incentive resolver',
        self::KIND_DISTRIBUTION_RESOLVER => 'distribution resolver',
        self::KIND_TRANSACTION_COMPILER => 'transaction compiler',
        self::KIND_CURRENCY => 'currency',
        self::KIND_SORTER => 'program group sorter',
        self::KIND_POST_CONVERSION_ACTION => 'post-conversion action',
        self::KIND_POST_ALLOCATION_ACTION => 'post-allocation action',
    ];

    /**
     * Validate a recipe array against the schema and Siren's live registries.
     *
     * Returns an array of error arrays. An empty return means the recipe is
     * valid. Structural problems come from the JSON Schema pass; registry
     * problems from the PHP follow-up.
     *
     * Each error carries:
     * - `path` — dot-notation location in the recipe (dev-oriented).
     * - `message` — terse, developer-targeted (often includes a list of valid
     *   values for the field).
     * - `code` — optional identifier. `MISSING_CAPABILITY` means the referenced
     *   id is a registry key that isn't present on this install (usually
     *   because an extension that provides it isn't active). Absent `code`
     *   means a generic validation failure.
     * - `humanMessage` — optional plain-English message intended for end users.
     *   Present whenever `code` is set.
     * - `kind`, `capability` — present when `code === 'MISSING_CAPABILITY'`;
     *   let API consumers render custom UI per kind/id without parsing text.
     *
     * @param array<mixed> $recipe The decoded recipe payload.
     * @return array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}>
     */
    public function validate(array $recipe): array
    {
        $errors = [];

        try {
            $this->jsonSchemaValidator->validate($recipe, $this->schemaPath);
        } catch (ValidationError $e) {
            foreach ($e->failures as $failure) {
                $errors[] = [
                    'path' => $failure->path,
                    'message' => $failure->message,
                ];
            }
        }

        $this->validateProgramRegistries($recipe, $errors);
        $this->validateProgramGroupRegistries($recipe, $errors);
        $this->validateDistributorRegistries($recipe, $errors);

        return $errors;
    }

    /**
     * Registry-membership checks for programs. Skips fields that are missing,
     * null, or the wrong basic type — JSON Schema reports those.
     *
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string}> $errors
     */
    protected function validateProgramRegistries(array $recipe, array &$errors): void
    {
        if (!isset($recipe['programs']) || !is_array($recipe['programs'])) {
            return;
        }

        $validIncentiveTypes = $this->incentiveStorage->getKeys();
        $validResolverTypes = $this->incentiveResolverStorage->getKeys();
        $validUnits = $this->currencyProvider->getCurrencyIdentifiers();
        $validEngagementTypes = $this->engagementTriggerProvider->getKeys();

        foreach ($recipe['programs'] as $key => $program) {
            if (!is_array($program)) {
                continue;
            }

            $prefix = "programs.{$key}";

            $this->checkInSet($program, 'incentiveType', $validIncentiveTypes, $prefix, self::KIND_INCENTIVE, $errors);
            $this->checkInSet($program, 'incentiveResolverType', $validResolverTypes, $prefix, self::KIND_INCENTIVE_RESOLVER, $errors);
            $this->checkInSet($program, 'units', $validUnits, $prefix, self::KIND_CURRENCY, $errors);

            if (isset($program['engagementTypes']) && is_array($program['engagementTypes'])) {
                foreach ($program['engagementTypes'] as $i => $engagement) {
                    if (!is_array($engagement)) {
                        continue;
                    }
                    if (!isset($engagement['type']) || !is_string($engagement['type'])) {
                        continue;
                    }
                    if (!in_array($engagement['type'], $validEngagementTypes, true)) {
                        $errors[] = $this->buildUnknownValueError(
                            "{$prefix}.engagementTypes.{$i}.type",
                            self::KIND_ENGAGEMENT,
                            $engagement['type'],
                            $validEngagementTypes
                        );
                    }
                }
            }

            if (isset($program['transactionCompilers']) && is_array($program['transactionCompilers'])) {
                foreach ($program['transactionCompilers'] as $compiler) {
                    if (!is_string($compiler)) {
                        continue;
                    }
                    if (!in_array($compiler, self::VALID_TRANSACTION_COMPILERS, true)) {
                        $errors[] = $this->buildUnknownValueError(
                            "{$prefix}.transactionCompilers",
                            self::KIND_TRANSACTION_COMPILER,
                            $compiler,
                            self::VALID_TRANSACTION_COMPILERS
                        );
                    }
                }
            }

            if (isset($program['postConversionActions']) && is_array($program['postConversionActions'])) {
                $validActionTypes = $this->postConversionActionProvider->getKeys();
                foreach ($program['postConversionActions'] as $i => $action) {
                    if (!is_array($action) || !isset($action['type']) || !is_string($action['type'])) {
                        continue;
                    }
                    if (!in_array($action['type'], $validActionTypes, true)) {
                        $errors[] = $this->buildUnknownValueError(
                            "{$prefix}.postConversionActions.{$i}.type",
                            self::KIND_POST_CONVERSION_ACTION,
                            $action['type'],
                            $validActionTypes
                        );
                    }
                }
            }
        }
    }

    /**
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string}> $errors
     */
    protected function validateProgramGroupRegistries(array $recipe, array &$errors): void
    {
        if (!isset($recipe['programGroups']) || !is_array($recipe['programGroups'])) {
            return;
        }

        $definedProgramKeys = (isset($recipe['programs']) && is_array($recipe['programs']))
            ? array_keys($recipe['programs'])
            : [];

        foreach ($recipe['programGroups'] as $key => $group) {
            if (!is_array($group)) {
                continue;
            }

            $prefix = "programGroups.{$key}";

            $this->checkInSet($group, 'sorter', self::VALID_SORTERS, $prefix, self::KIND_SORTER, $errors);

            if (isset($group['programs']) && is_array($group['programs'])) {
                foreach ($group['programs'] as $i => $programKey) {
                    if (!is_string($programKey)) {
                        continue;
                    }
                    if (!in_array($programKey, $definedProgramKeys, true)) {
                        $errors[] = [
                            'path' => "{$prefix}.programs.{$i}",
                            'message' => "Program key '{$programKey}' does not exist in the recipe's programs section.",
                        ];
                    }
                }
            }
        }
    }

    /**
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string}> $errors
     */
    protected function validateDistributorRegistries(array $recipe, array &$errors): void
    {
        if (!isset($recipe['distributors']) || !is_array($recipe['distributors'])) {
            return;
        }

        $validDistributionResolvers = $this->distributionResolverStorage->getKeys();
        $validUnits = $this->currencyProvider->getCurrencyIdentifiers();

        foreach ($recipe['distributors'] as $key => $distributor) {
            if (!is_array($distributor)) {
                continue;
            }

            $prefix = "distributors.{$key}";

            $this->checkInSet($distributor, 'distributionResolver', $validDistributionResolvers, $prefix, self::KIND_DISTRIBUTION_RESOLVER, $errors);
            $this->checkInSet($distributor, 'units', $validUnits, $prefix, self::KIND_CURRENCY, $errors);

            if (isset($distributor['postAllocationActions']) && is_array($distributor['postAllocationActions'])) {
                $validActionTypes = $this->postAllocationActionProvider->getKeys();
                foreach ($distributor['postAllocationActions'] as $i => $action) {
                    if (!is_array($action) || !isset($action['type']) || !is_string($action['type'])) {
                        continue;
                    }
                    if (!in_array($action['type'], $validActionTypes, true)) {
                        $errors[] = $this->buildUnknownValueError(
                            "{$prefix}.postAllocationActions.{$i}.type",
                            self::KIND_POST_ALLOCATION_ACTION,
                            $action['type'],
                            $validActionTypes
                        );
                    }
                }
            }
        }
    }

    /**
     * Check that a present string field is in the allowed set. Silently
     * skips missing, null, or non-string values — JSON Schema reports those.
     *
     * @param array<mixed> $data
     * @param array<string> $allowed
     * @param array<int, array<string, mixed>> $errors
     */
    protected function checkInSet(array $data, string $field, array $allowed, string $prefix, string $kind, array &$errors): void
    {
        if (!array_key_exists($field, $data)) {
            return;
        }

        if (!is_string($data[$field])) {
            return;
        }

        if (!in_array($data[$field], $allowed, true)) {
            $errors[] = $this->buildUnknownValueError(
                "{$prefix}.{$field}",
                $kind,
                $data[$field],
                $allowed
            );
        }
    }

    /**
     * Build an error entry for an unknown registry value. Distinguishes
     * extension-contributed kinds (MISSING_CAPABILITY — probably an extension
     * problem) from core-fixed kinds (UNKNOWN_VALUE — almost certainly a
     * malformed recipe) so API consumers can render the two differently.
     *
     * @param array<string> $allowed
     * @return array{path: string, message: string, code: string, humanMessage: string, kind: string, capability: string}
     */
    protected function buildUnknownValueError(string $path, string $kind, string $value, array $allowed): array
    {
        $descriptor = self::KIND_DESCRIPTIONS[$kind] ?? $kind;
        $humanValue = $this->humanizeIdentifier($value);

        if (in_array($kind, self::EXTENSION_CONTRIBUTED_KINDS, true)) {
            $code = 'MISSING_CAPABILITY';
            $humanMessage = sprintf(
                "This recipe uses the %s \"%s\", which isn't available on your site. " .
                "That's usually because an extension that provides it isn't installed or active. " .
                "Install the required extension, or contact the recipe's author for the full list of dependencies.",
                $descriptor,
                $humanValue
            );
        } else {
            $code = 'UNKNOWN_VALUE';
            $humanMessage = sprintf(
                "The %s \"%s\" in this recipe isn't a value Siren recognizes. " .
                "Double-check the recipe file for typos, or contact the recipe's author.",
                $descriptor,
                $humanValue
            );
        }

        return [
            'path' => $path,
            'message' => sprintf(
                "Invalid %s '%s'. Valid values: %s.",
                $kind,
                $value,
                implode(', ', $allowed)
            ),
            'code' => $code,
            'humanMessage' => $humanMessage,
            'kind' => $kind,
            'capability' => $value,
        ];
    }

    /**
     * Best-effort camelCase → "Title Case" conversion so unknown registry ids
     * read as English in the humanMessage. Falls back to the raw id if the
     * conversion produces garbage.
     */
    protected function humanizeIdentifier(string $id): string
    {
        if ($id === '') {
            return $id;
        }
        $spaced = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $id);
        if (!is_string($spaced) || $spaced === '') {
            return $id;
        }
        return ucfirst(strtolower($spaced));
    }
}
