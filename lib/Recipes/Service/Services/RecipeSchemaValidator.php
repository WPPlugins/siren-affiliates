<?php

namespace Siren\Recipes\Service\Services;

use Siren\Vendor\PHPNomad\JsonSchema\Exceptions\ValidationError;
use Siren\Vendor\PHPNomad\JsonSchema\Interfaces\JsonSchemaValidatorStrategy;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Recipes\Service\Events\RecipeValidationRequested;
use Siren\Recipes\Core\Models\RecipePayload;
use Siren\Recipes\Core\Models\RecipeVariables;
use Siren\Engagements\Core\Interfaces\HasConfiguredTriggers;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Core\Interfaces\RequiresCapability;
use Siren\Users\Service\Services\CapabilityService;

/**
 * Validates a recipe array.
 *
 * Structural checks (required fields, types, enums, refs) are delegated to
 * recipe.schema.json via the JsonSchemaValidatorStrategy abstraction.
 * Registry-membership checks that can't be expressed in static JSON Schema run
 * in PHP after the schema pass and accumulate errors into the same flat
 * {path, message} array. They verify incentive types, engagement triggers,
 * currencies, transaction compilers, sorters, and cross-references against
 * Siren's live registries. Stanzas whose registries ship only with some
 * editions, such as distributors, are checked by their own domain through
 * {@see RecipeValidationRequested}.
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
        protected PostConversionActionStrategyProvider $postConversionActionProvider,
        protected EntitlementTokenProvider $entitlements,
        protected CapabilityService $capabilities,
        protected EngagementCalculationStrategyProviderService $engagementCalculations,
        protected EventStrategy $events,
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
    public const KIND_DISTRIBUTION_RESOLVER = 'distributionResolver';
    private const KIND_TRANSACTION_COMPILER = 'transactionCompiler';
    public const KIND_CURRENCY = 'units';
    private const KIND_SORTER = 'sorter';
    private const KIND_POST_CONVERSION_ACTION = 'postConversionAction';
    public const KIND_POST_ALLOCATION_ACTION = 'postAllocationAction';
    /** A key a distributor's program limit names in the recipe's programs or programGroups stanza. */
    public const KIND_PROGRAM_LIMIT_KEY = 'programLimitKey';
    /** The kind of record a recipe variable stands for, its `type`. */
    public const KIND_VARIABLE_TYPE = 'variableType';
    private const KIND_PLAN = 'plan';

    /**
     * Recipe stanzas that only a paid plan covers, and the capability each one
     * needs. Derived from the recipe itself, so no client can drop a field to
     * escape the check.
     *
     * @var array<string, string>
     */
    private const STANZA_CAPABILITIES = [
        'programGroups' => Capabilities::ProgramGroups,
        'distributors' => Capabilities::Distributors,
        'currencies' => Capabilities::CustomCurrencies,
        'collaboratorGroups' => Capabilities::CollaboratorGroups,
    ];

    /**
     * Collaborator binding target types that only a paid plan covers, and
     * the capability each one needs.
     *
     * @var array<string, string>
     */
    private const BINDING_CAPABILITIES = [
        'distributor' => Capabilities::Distributors,
        'collaboratorGroup' => Capabilities::CollaboratorGroups,
    ];

    /**
     * Recipe stanzas that only a domain from a paid edition applies, with the
     * noun a merchant reads and the plan that includes it. That domain says
     * so through {@see RecipeValidationRequested::handles()}. Where it isn't
     * loaded, the stanza is refused rather than left out.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const EDITION_STANZAS = [
        'autofulfillers' => ['automatic payouts', 'essentials'],
    ];

    /**
     * Recipe stanzas that only Siren Cloud applies, with the noun a merchant
     * reads. No WordPress plan includes them, so the refusal names Siren
     * Cloud rather than a plan to upgrade to. Cloud's domain says it handles
     * the stanza through {@see RecipeValidationRequested::handles()}.
     *
     * @var array<string, string>
     */
    public const CLOUD_STANZAS = [
        'notifications' => 'notifications',
        'customEvents' => 'events of your own',
    ];

    /**
     * Recipe stanzas that only a site keeping that kind of record applies,
     * with the noun a merchant reads. A site that reads its records from
     * Siren Cloud keeps none of its own, so the owning domain says it
     * handles the stanza only where its tables are.
     *
     * @var array<string, string>
     */
    public const RECORD_STANZAS = [
        'products' => 'products',
    ];

    /** Plain nouns for the message a merchant reads, one per gated capability. */
    private const CAPABILITY_NOUNS = [
        Capabilities::ProgramGroups => 'program groups',
        Capabilities::Distributors => 'distributors',
        Capabilities::CustomCurrencies => 'custom currencies',
        Capabilities::CollaboratorGroups => 'collaborator groups',
        Capabilities::ReportingLineOverrides => 'reporting-line overrides',
        Capabilities::CustomerSuppressionFilters => 'customer filters',
        Capabilities::StripePayouts => 'Stripe payouts',
        Capabilities::PayPalPayouts => 'PayPal payouts',
        Capabilities::CustomerLinking => 'lifetime customer links',
        Capabilities::ProductOwnership => 'product owners',
        Capabilities::NotificationRules => 'custom notifications',
    ];

    /**
     * Fields inside a stanza's entries that only a paid plan covers, as
     * stanza => [field => capability]. A recipe that fills one in needs the
     * capability even though the stanza itself is open to every plan.
     *
     * Customer filters are a field rather than a registry choice here
     * because their registry ships only with Plus, and this check has to
     * hold on the builds that do not ship it.
     *
     * @var array<string, array<string, string>>
     */
    private const ENTRY_FIELD_CAPABILITIES = [
        'programs' => ['engagementFilters' => Capabilities::CustomerSuppressionFilters],
        'distributors' => ['metricFilters' => Capabilities::CustomerSuppressionFilters],
    ];

    /**
     * Capability-gated triggers whose implementations do not ship in lower
     * editions. Keep their requirements here so those editions can still
     * explain which plan a recipe needs when the registry cannot resolve the
     * strategy class.
     *
     * @var array<string, string>
     */
    private const ENGAGEMENT_TRIGGER_CAPABILITIES = [
        'opportunityBoundToCollaborator' => Capabilities::CustomerLinking,
    ];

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
        self::KIND_PROGRAM_LIMIT_KEY => 'program or program group key',
        self::KIND_VARIABLE_TYPE => 'record kind',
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

        $this->validatePlanCapabilities($recipe, $errors);
        $this->validateCustomEventReferences($recipe, $errors);
        $this->validateProgramRegistries($recipe, $errors);
        $this->validateProgramGroupRegistries($recipe, $errors);
        $this->validateEnrollerReferences($recipe, $errors);
        $this->validateEnrollerConditionSets($recipe, $errors);

        // Stanzas whose ids come from registries only some editions ship,
        // such as distributors, are checked by the domains that own them.
        $extended = new RecipeValidationRequested($recipe, $this);
        $this->events->broadcast($extended);
        $this->refuseStanzasNoDomainHandles($recipe, $extended, $errors);

        return array_merge($errors, $extended->getErrors());
    }

    /**
     * A stanza from {@see EDITION_STANZAS} that no loaded domain took charge
     * of names a feature this edition doesn't ship. Refusing it here keeps a
     * recipe from applying with that part quietly left out.
     *
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string, plan?: string|null}> $errors
     */
    protected function refuseStanzasNoDomainHandles(array $recipe, RecipeValidationRequested $extended, array &$errors): void
    {
        foreach (self::EDITION_STANZAS as $stanza => [$noun, $plan]) {
            if ($this->entriesOf($recipe, $stanza) === [] || $extended->isHandled($stanza)) {
                continue;
            }

            $errors[] = [
                'path' => $stanza,
                'message' => "Recipe uses '{$stanza}', which this edition of Siren does not include.",
                'code' => 'PLAN_UPGRADE_REQUIRED',
                'humanMessage' => sprintf(
                    'This recipe uses %s, which the %s plan includes. Upgrade your plan to apply it.',
                    $noun,
                    ucfirst($plan)
                ),
                'kind' => self::KIND_PLAN,
                'capability' => $stanza,
                'plan' => $plan,
            ];
        }

        foreach (self::RECORD_STANZAS as $stanza => $noun) {
            if ($this->entriesOf($recipe, $stanza) === [] || $extended->isHandled($stanza)) {
                continue;
            }

            $errors[] = [
                'path' => $stanza,
                'message' => "Recipe uses '{$stanza}', which this site keeps no records of.",
                'humanMessage' => sprintf(
                    'This site keeps no %s of its own, so the recipe\'s %s can\'t be applied here. Apply it where the %s are kept, such as Siren Cloud.',
                    $noun,
                    $noun,
                    $noun
                ),
            ];
        }

        foreach (self::CLOUD_STANZAS as $stanza => $noun) {
            if ($this->entriesOf($recipe, $stanza) === [] || $extended->isHandled($stanza)) {
                continue;
            }

            $errors[] = [
                'path' => $stanza,
                'message' => "Recipe uses '{$stanza}', which only Siren Cloud applies.",
                'code' => 'PLAN_UPGRADE_REQUIRED',
                'humanMessage' => sprintf(
                    'This recipe includes %s, which only Siren Cloud sends. Remove the %s section to apply it on this site.',
                    $noun,
                    $noun
                ),
                'kind' => self::KIND_PLAN,
                'capability' => $stanza,
                'plan' => null,
            ];
        }
    }

    /**
     * Guard against applying a recipe that uses a feature the site's plan does
     * not cover. Distinct from the registry checks below: those catch a value
     * an inactive extension would have contributed; this catches a whole
     * capability the plan itself withholds, so it gets its own code and names
     * the plan instead of telling the merchant to install something.
     *
     * The requirement comes from the recipe's own stanzas, never from a field
     * the caller supplies, so it cannot be sidestepped by editing the request.
     * What the site is entitled to comes from
     * {@see \Siren\Users\Core\Interfaces\EntitlementTokenProvider}, which
     * each platform answers from its own source of truth. An unrestricted
     * session (null tokens) skips the check entirely.
     *
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string, plan?: string|null}> $errors
     */
    protected function validatePlanCapabilities(array $recipe, array &$errors): void
    {
        $tokens = $this->entitlements->getEntitlements();
        if ($tokens === null) {
            return;
        }

        foreach (self::STANZA_CAPABILITIES as $stanza => $capability) {
            if (empty($recipe[$stanza]) || !is_array($recipe[$stanza])) {
                continue;
            }

            if ($this->capabilities->grants($tokens, $capability)) {
                continue;
            }

            $errors[] = $this->planUpgradeError(
                $stanza,
                "Recipe uses '{$stanza}', which this site's plan does not include.",
                $capability
            );
        }

        // A collaborator bound to a distributor or a collaborator group,
        // whether the recipe creates it or names one that exists, needs the
        // same plan as the stanza. One error per feature is enough, however
        // many collaborators name it.
        $refused = [];
        foreach ($this->entriesOf($recipe, 'collaborators') as $key => $collaborator) {
            $bindings = $collaborator['bindings'] ?? null;
            if (!is_array($bindings)) {
                continue;
            }

            foreach ($bindings as $i => $binding) {
                $type = is_array($binding) ? ($binding['targetType'] ?? null) : null;
                $capability = is_string($type) ? (self::BINDING_CAPABILITIES[$type] ?? null) : null;

                if ($capability === null || isset($refused[$capability]) || $this->capabilities->grants($tokens, $capability)) {
                    continue;
                }

                $refused[$capability] = true;
                $errors[] = $this->planUpgradeError(
                    "collaborators.{$key}.bindings.{$i}",
                    "Recipe adds collaborators to {$type} records, which this site's plan does not include.",
                    $capability
                );
            }
        }

        // Owners on products need product ownership, once however many
        // products name them.
        foreach ($this->entriesOf($recipe, 'products') as $key => $product) {
            if (!is_array($product['owners'] ?? null) || $product['owners'] === []) {
                continue;
            }

            if (!$this->capabilities->grants($tokens, Capabilities::ProductOwnership)) {
                $errors[] = $this->planUpgradeError(
                    "products.{$key}.owners",
                    "Recipe sets product owners, which this site's plan does not include.",
                    Capabilities::ProductOwnership
                );
            }

            break;
        }

        // A trigger from a higher tier needs that tier's capability. An id no
        // registry holds is reported by the registry checks, not here.
        foreach ($this->entriesOf($recipe, 'programs') as $key => $program) {
            if (!isset($program['engagementTypes']) || !is_array($program['engagementTypes'])) {
                continue;
            }

            foreach ($program['engagementTypes'] as $i => $engagement) {
                $type = is_array($engagement) ? ($engagement['type'] ?? null) : null;
                if (!is_string($type) || $type === '' || str_starts_with($type, RecipePayload::CUSTOM_EVENT_PREFIX)) {
                    continue;
                }

                $capability = self::ENGAGEMENT_TRIGGER_CAPABILITIES[$type] ?? null;
                $strategy = $this->engagementTriggerProvider->get($type);
                if ($capability === null && $strategy instanceof RequiresCapability) {
                    $capability = $strategy->getRequiredCapability();
                }

                if ($capability === null) {
                    continue;
                }

                if ($this->capabilities->grants($tokens, $capability)) {
                    continue;
                }

                $errors[] = $this->planUpgradeError(
                    "programs.{$key}.engagementTypes.{$i}.type",
                    "Recipe uses the '{$type}' engagement trigger, which this site's plan does not include.",
                    $capability
                );
            }
        }

        // A calculation from a higher tier (Pro's upline and downline
        // cascades) needs that tier's capability, wherever it is chosen.
        // Distributors check their metric calculations the same way, from
        // the Distributions domain.
        foreach (['programs' => $this->engagementCalculations] as $stanza => $calculations) {
            if (empty($recipe[$stanza]) || !is_array($recipe[$stanza])) {
                continue;
            }

            foreach ($recipe[$stanza] as $key => $entity) {
                if (!is_array($entity) || !isset($entity['engagementTypes']) || !is_array($entity['engagementTypes'])) {
                    continue;
                }

                foreach ($entity['engagementTypes'] as $i => $engagement) {
                    $calculationType = is_array($engagement) ? ($engagement['calculationType'] ?? null) : null;
                    if (!is_string($calculationType) || $calculationType === '') {
                        continue;
                    }

                    $strategy = $calculations->get($calculationType);
                    if (!$strategy instanceof RequiresCapability) {
                        continue;
                    }

                    $capability = $strategy->getRequiredCapability();
                    if ($this->capabilities->grants($tokens, $capability)) {
                        continue;
                    }

                    $errors[] = $this->planUpgradeError(
                        "{$stanza}.{$key}.engagementTypes.{$i}.calculationType",
                        "Recipe uses the '{$calculationType}' calculation, which this site's plan does not include.",
                        $capability
                    );
                }
            }
        }

        // A post-conversion action from a higher tier (Plus's binding of the
        // winning collaborator to the customer for life) needs that tier's
        // capability. An id no registry holds is reported by the registry
        // checks, not here.
        foreach ($this->entriesOf($recipe, 'programs') as $key => $program) {
            if (!isset($program['postConversionActions']) || !is_array($program['postConversionActions'])) {
                continue;
            }

            foreach ($program['postConversionActions'] as $i => $action) {
                $type = is_array($action) ? ($action['type'] ?? null) : null;
                if (!is_string($type) || $type === '') {
                    continue;
                }

                $strategy = $this->postConversionActionProvider->get($type);
                if (!$strategy instanceof RequiresCapability) {
                    continue;
                }

                $capability = $strategy->getRequiredCapability();
                if ($this->capabilities->grants($tokens, $capability)) {
                    continue;
                }

                $errors[] = $this->planUpgradeError(
                    "programs.{$key}.postConversionActions.{$i}.type",
                    "Recipe uses the '{$type}' action, which this site's plan does not include.",
                    $capability
                );
            }
        }

        // Plan-only fields inside stanzas every plan may use.
        foreach (self::ENTRY_FIELD_CAPABILITIES as $stanza => $fields) {
            foreach ($this->entriesOf($recipe, $stanza) as $key => $entry) {
                foreach ($fields as $field => $capability) {
                    if (empty($entry[$field]) || $this->capabilities->grants($tokens, $capability)) {
                        continue;
                    }

                    $errors[] = $this->planUpgradeError(
                        "{$stanza}.{$key}.{$field}",
                        "Recipe uses '{$stanza}.{$key}.{$field}', which this site's plan does not include.",
                        $capability
                    );
                }
            }
        }

        // An automatic payout through a method from a higher tier (Plus's
        // PayPal and Stripe payouts) is checked where automatic payouts
        // live, in the Essentials domain.
    }

    /**
     * The array entries of one recipe stanza, keyed as the recipe keys them.
     *
     * @param array<mixed> $recipe
     * @return array<int|string, array<mixed>>
     */
    public function entriesOf(array $recipe, string $stanza): array
    {
        if (!isset($recipe[$stanza]) || !is_array($recipe[$stanza])) {
            return [];
        }

        return array_filter($recipe[$stanza], 'is_array');
    }

    /**
     * The capability a plan needs to cover `$stanza`, from
     * {@see STANZA_CAPABILITIES}, or null when every plan covers it. A recipe
     * variable's type needs what the stanza it stands for needs
     * ({@see \Siren\Recipes\Service\Listeners\ValidateRecipeVariables}).
     */
    public static function capabilityForStanza(string $stanza): ?string
    {
        return self::STANZA_CAPABILITIES[$stanza] ?? null;
    }

    /**
     * One PLAN_UPGRADE_REQUIRED error naming the plan that covers the capability.
     *
     * @return array{path: string, message: string, code: string, humanMessage: string, kind: string, capability: string, plan: string|null}
     */
    public function planUpgradeError(string $path, string $message, string $capability): array
    {
        $noun = self::CAPABILITY_NOUNS[$capability] ?? $capability;
        $plan = $this->capabilities->minimumTierFor($capability);

        return [
            'path' => $path,
            'message' => $message,
            'code' => 'PLAN_UPGRADE_REQUIRED',
            'humanMessage' => $plan === null
                ? sprintf('This recipe uses %s, which your plan does not include.', $noun)
                : sprintf(
                    'This recipe uses %s, which the %s plan includes. Upgrade your plan to apply it.',
                    $noun,
                    ucfirst($plan)
                ),
            'kind' => self::KIND_PLAN,
            'capability' => $capability,
            'plan' => $plan,
        ];
    }

    /**
     * The engagement trigger ids a recipe may name. A strategy that stands
     * for an org's own events is left out: its own id names no event, and an
     * event's id belongs to one org. A recipe names those as
     * `customEvent:<key>` instead.
     *
     * @return list<string>
     */
    protected function recipeTriggerKeys(): array
    {
        return array_values(array_filter(
            array_map('strval', $this->engagementTriggerProvider->getKeys()),
            fn (string $id): bool => !$this->engagementTriggerProvider->get($id) instanceof HasConfiguredTriggers
        ));
    }

    /**
     * Every `customEvent:<key>` a program or distributor names must be an
     * event in the recipe's customEvents stanza.
     *
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}> $errors
     */
    protected function validateCustomEventReferences(array $recipe, array &$errors): void
    {
        $defined = array_map('strval', array_keys($this->entriesOf($recipe, 'customEvents')));

        foreach (['programs', 'distributors'] as $stanza) {
            foreach ($this->entriesOf($recipe, $stanza) as $key => $entity) {
                if (!isset($entity['engagementTypes']) || !is_array($entity['engagementTypes'])) {
                    continue;
                }

                foreach ($entity['engagementTypes'] as $i => $engagement) {
                    $type = is_array($engagement) ? ($engagement['type'] ?? null) : null;

                    if (!is_string($type) || !str_starts_with($type, RecipePayload::CUSTOM_EVENT_PREFIX)) {
                        continue;
                    }

                    $eventKey = substr($type, strlen(RecipePayload::CUSTOM_EVENT_PREFIX));

                    if (in_array($eventKey, $defined, true)) {
                        continue;
                    }

                    $errors[] = [
                        'path' => "{$stanza}.{$key}.engagementTypes.{$i}.type",
                        'message' => "'{$type}' names no event in the recipe's customEvents.",
                        'humanMessage' => sprintf(
                            'This recipe uses an event called "%s" that it doesn\'t define. Add it to the recipe\'s events, or remove it from "%s".',
                            $eventKey,
                            is_string($entity['name'] ?? null) ? $entity['name'] : (string) $key
                        ),
                    ];
                }
            }
        }
    }

    /**
     * Registry-membership checks for programs. Skips fields that are missing,
     * null, or the wrong basic type — JSON Schema reports those.
     *
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}> $errors
     */
    protected function validateProgramRegistries(array $recipe, array &$errors): void
    {
        if (!isset($recipe['programs']) || !is_array($recipe['programs'])) {
            return;
        }

        $validIncentiveTypes = $this->incentiveStorage->getKeys();
        $validResolverTypes = $this->incentiveResolverStorage->getKeys();
        $validUnits = $this->validUnits($recipe);
        $validEngagementTypes = $this->recipeTriggerKeys();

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
                    // validateCustomEventReferences() checks the recipe's own events.
                    if (str_starts_with($engagement['type'], RecipePayload::CUSTOM_EVENT_PREFIX)) {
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
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}> $errors
     */
    protected function validateProgramGroupRegistries(array $recipe, array &$errors): void
    {
        if (!isset($recipe['programGroups']) || !is_array($recipe['programGroups'])) {
            return;
        }

        $definedProgramKeys = RecipeVariables::keysFor($recipe, 'programs');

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
     * The places an enroller names by key, by the stanza the keys point into:
     * the field's kind, with the noun a message names it by, and the stanza.
     */
    private const ENROLLER_PLACE_KINDS = [
        'Program' => ['Program', 'program', 'programs'],
        'Distributor' => ['Distributor', 'distributor', 'distributors'],
        'Group' => ['Collaborator group', 'collaborator group', 'collaboratorGroups'],
    ];

    /**
     * Each key an enroller names must be a record the recipe makes, in the
     * stanza for its kind, and no key may be on both the add and the remove
     * list of its kind. Every edition checks this, since every edition takes
     * the stanza. What the enroller save checks is left to the save, such as
     * a time limit over its longest, a moment this site doesn't offer, or an
     * enroller with no place at all. Shapes are left to the JSON Schema.
     *
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}> $errors
     */
    protected function validateEnrollerReferences(array $recipe, array &$errors): void
    {
        foreach ($this->entriesOf($recipe, 'enrollers') as $key => $enroller) {
            $name = is_string($enroller['name'] ?? null) && $enroller['name'] !== '' ? $enroller['name'] : (string) $key;

            foreach (self::ENROLLER_PLACE_KINDS as $kind => [$label, $noun, $stanza]) {
                $places = $this->entriesOf($recipe, $stanza);
                $defined = array_map('strval', array_keys($places));
                $added = [];

                foreach (['add', 'remove'] as $direction) {
                    $field = "{$direction}{$kind}Keys";
                    $keys = $enroller[$field] ?? null;

                    if (!is_array($keys)) {
                        continue;
                    }

                    foreach ($keys as $i => $placeKey) {
                        if (!is_string($placeKey)) {
                            continue;
                        }

                        $path = "enrollers.{$key}.{$field}.{$i}";

                        if (!in_array($placeKey, $defined, true)) {
                            $errors[] = [
                                'path' => $path,
                                'message' => "{$label} key '{$placeKey}' does not exist in the recipe's {$stanza} section.",
                                'humanMessage' => sprintf(
                                    'The enroller "%s" in this recipe names a %s the recipe doesn\'t make. Add it to the recipe, or remove it from the enroller.',
                                    $name,
                                    $noun
                                ),
                            ];

                            continue;
                        }

                        if ($direction === 'add') {
                            $added[$placeKey] = true;

                            continue;
                        }

                        if (isset($added[$placeKey])) {
                            $errors[] = [
                                'path' => $path,
                                'message' => "{$label} key '{$placeKey}' is on both add{$kind}Keys and remove{$kind}Keys.",
                                'humanMessage' => sprintf(
                                    'The enroller "%s" in this recipe adds people to the %s "%s" and also takes them out of it. Leave it on one of the two lists.',
                                    $name,
                                    $noun,
                                    is_string($places[$placeKey]['name'] ?? null) && $places[$placeKey]['name'] !== '' ? $places[$placeKey]['name'] : $placeKey
                                ),
                            ];
                        }
                    }
                }
            }
        }
    }

    /**
     * An enroller's `setKey` must name a set in the recipe's `conditionSets`,
     * as its places must name records the recipe makes. Every edition checks
     * this. What a set's conditions name is checked where condition sets
     * ship, when the set is made, since only that build knows which settings
     * name records, and a set it can't make is skipped rather than refused.
     *
     * @param array<mixed> $recipe
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}> $errors
     */
    protected function validateEnrollerConditionSets(array $recipe, array &$errors): void
    {
        $sets = array_map('strval', array_keys($this->entriesOf($recipe, 'conditionSets')));

        foreach ($this->entriesOf($recipe, 'enrollers') as $key => $enroller) {
            $setKey = $enroller['setKey'] ?? null;

            if (!is_string($setKey) || in_array($setKey, $sets, true)) {
                continue;
            }

            $name = is_string($enroller['name'] ?? null) && $enroller['name'] !== '' ? $enroller['name'] : (string) $key;
            $errors[] = [
                'path' => "enrollers.{$key}.setKey",
                'message' => "Condition set key '{$setKey}' does not exist in the recipe's conditionSets section.",
                'humanMessage' => sprintf(
                    'The enroller "%s" in this recipe starts from a condition set the recipe doesn\'t include. Add it to the recipe, or remove it from the enroller.',
                    $name
                ),
            ];
        }
    }

    /**
     * The currencies a recipe may name in `units`: the site's own, and the
     * ones the recipe defines itself.
     *
     * A currency the recipe defines is created under its `code`, or under its
     * key when it gives none ({@see \Siren\Recipes\Service\Listeners\CreateRecipeCurrencies}),
     * and a program's `units` is stored as written. So the code is what a
     * program names. The key stays accepted, as it always was. The catalog's
     * Customer Rewards Program names its `STORE_CREDIT` code, which this
     * refused before.
     *
     * @param array<mixed> $recipe
     * @return array<string>
     */
    public function validUnits(array $recipe): array
    {
        $validUnits = $this->currencyProvider->getCurrencyIdentifiers();

        if (isset($recipe['currencies']) && is_array($recipe['currencies'])) {
            foreach ($recipe['currencies'] as $key => $currency) {
                $validUnits[] = (string) $key;

                if (is_array($currency) && isset($currency['code']) && is_string($currency['code']) && $currency['code'] !== '') {
                    $validUnits[] = $currency['code'];
                }
            }
        }

        return array_values(array_unique($validUnits));
    }

    /**
     * Check that a present string field is in the allowed set. Silently
     * skips missing, null, or non-string values — JSON Schema reports those.
     *
     * @param array<mixed> $data
     * @param array<string> $allowed
     * @param array<int, array{path: string, message: string, code?: string, humanMessage?: string, kind?: string, capability?: string}> $errors
     */
    public function checkInSet(array $data, string $field, array $allowed, string $prefix, string $kind, array &$errors): void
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
    public function buildUnknownValueError(string $path, string $kind, string $value, array $allowed): array
    {
        $descriptor = self::KIND_DESCRIPTIONS[$kind] ?? $kind;
        $humanValue = $this->humanizeIdentifier($value);

        if (in_array($kind, self::EXTENSION_CONTRIBUTED_KINDS, true)) {
            $code = 'MISSING_CAPABILITY';
            $humanMessage = sprintf(
                // Worded for every platform. A WordPress site gets the capability
                // from a plugin, and a hosted account gets it from a connected
                // integration, so the message names neither.
                "This recipe uses the %s \"%s\", which isn't available here yet. " .
                "That's usually because the integration that provides it isn't set up or active. " .
                "Set up that integration, or contact the recipe's author for the full list of dependencies.",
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
