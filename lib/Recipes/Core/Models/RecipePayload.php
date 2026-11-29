<?php

namespace Siren\Recipes\Core\Models;

/**
 * Typed data container (not a database model) that carries a validated
 * recipe configuration through the event pipeline. Covers the declarative
 * surface defined by recipe.schema.json: programs, program groups,
 * distributors, collaborators (with nested aliases and bindings),
 * cross-system mappings, plus site-wide tracking and commerce settings,
 * and, on Siren Cloud, notification rules.
 *
 * @see \Siren\Recipes\Core\Models\Builders\RecipePayloadBuilder
 * @see \Siren\Recipes\Core\Events\RecipeApplyRequested
 */
class RecipePayload
{
    /** What starts a program's or distributor's reference to one of the recipe's own events. */
    public const CUSTOM_EVENT_PREFIX = 'customEvent:';

    protected string $name;
    protected string $description;
    /** @var array<string, array<mixed>> */
    protected array $programs;
    /** @var array<string, array<mixed>> */
    protected array $programGroups;
    /** @var array<string, array<mixed>> */
    protected array $distributors;
    /** @var array<string, array<mixed>> */
    protected array $collaboratorGroups;
    /** @var array<string, array<mixed>> */
    protected array $collaborators;
    /** @var list<array<mixed>> */
    protected array $mappings;
    /** @var array<string, mixed> */
    protected array $tracking;
    /** @var array<string, mixed> */
    protected array $commerce;
    /** @var array<string, array<mixed>> */
    protected array $currencies;
    /** @var array<string, array<mixed>> */
    protected array $autofulfillers;
    /** @var array<string, array<mixed>> */
    protected array $notifications;

    /** @var array<string, array<mixed>> */
    protected array $products;

    /** @var array<string, array<mixed>> */
    protected array $customEvents;

    /** @var array<string, array<mixed>> */
    protected array $enrollers;

    /** @var array<string, array<mixed>> */
    protected array $conditionSets;

    /** @var array<string, array<mixed>> */
    protected array $variables;
    protected int $version;
    protected ?string $recipeId;

    /**
     * Constructs a new RecipePayload with the given recipe configuration.
     *
     * @param string $name The recipe name.
     * @param string $description The recipe description.
     * @param array<string, array<mixed>> $programs Keyed program definitions.
     * @param array<string, array<mixed>> $programGroups Keyed program group definitions.
     * @param array<string, array<mixed>> $distributors Keyed distributor definitions.
     * @param int $version Schema version.
     * @param string|null $recipeId The Beacon recipe ID, if fetched from Beacon.
     * @param array<string, array<mixed>> $collaboratorGroups Keyed collaborator group definitions.
     * @param array<string, array<mixed>> $collaborators Keyed collaborator definitions.
     * @param array<int, array<mixed>> $mappings List of cross-system mapping entries.
     * @param array<string, mixed> $tracking Site-wide attribution settings.
     * @param array<string, mixed> $commerce Site-wide commerce settings.
     * @param array<string, array<mixed>> $currencies Keyed custom-currency definitions.
     * @param array<string, array<mixed>> $autofulfillers Keyed autofulfiller definitions.
     * @param array<string, array<mixed>> $notifications Keyed notification rule definitions.
     * @param array<string, array<mixed>> $products Keyed product definitions.
     * @param array<string, array<mixed>> $customEvents Keyed definitions of the org's own trigger events.
     * @param array<string, array<mixed>> $enrollers Keyed enroller definitions.
     * @param array<string, array<mixed>> $variables Records the site already has, keyed by variable identifier ({@see RecipeVariables}).
     * @param array<string, array<mixed>> $conditionSets Keyed condition set definitions.
     */
    public function __construct(
        string  $name,
        string  $description,
        array   $programs,
        array   $programGroups,
        array   $distributors,
        int     $version,
        ?string $recipeId = null,
        array   $collaboratorGroups = [],
        array   $collaborators = [],
        array   $mappings = [],
        array   $tracking = [],
        array   $commerce = [],
        array   $currencies = [],
        array   $autofulfillers = [],
        array   $notifications = [],
        array   $products = [],
        array   $customEvents = [],
        array   $enrollers = [],
        array   $variables = [],
        array   $conditionSets = []
    ) {
        if ($version < 1) {
            throw new \InvalidArgumentException('Recipe version must be at least 1.');
        }

        $this->name = $name;
        $this->description = $description;
        $this->programs = $programs;
        $this->programGroups = $programGroups;
        $this->distributors = $distributors;
        $this->currencies = $currencies;
        $this->autofulfillers = $autofulfillers;
        $this->notifications = $notifications;
        $this->products = $products;
        $this->customEvents = $customEvents;
        $this->enrollers = $enrollers;
        $this->conditionSets = $conditionSets;
        $this->variables = $variables;
        $this->version = $version;
        $this->recipeId = $recipeId;
        $this->collaboratorGroups = $collaboratorGroups;
        $this->collaborators = $collaborators;
        $this->mappings = $mappings;
        $this->tracking = $tracking;
        $this->commerce = $commerce;
    }

    public function getRecipeId(): ?string
    {
        return $this->recipeId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function getPrograms(): array
    {
        return $this->programs;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function getProgramGroups(): array
    {
        return $this->programGroups;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function getDistributors(): array
    {
        return $this->distributors;
    }

    /**
     * Returns all custom currency definitions keyed by string identifier.
     *
     * @return array<string, array{code: string, name: string, symbol: string, symbolPosition: string, exchangeRate: int}>
     */
    public function getCurrencies(): array
    {
        return $this->currencies;
    }

    /**
     * Returns all autofulfiller definitions keyed by string identifier.
     *
     * @return array<string, array{currency: string, method: string}>
     */
    public function getAutofulfillers(): array
    {
        return $this->autofulfillers;
    }

    /**
     * Returns the product definitions keyed by recipe-local identifier: each
     * names a product by SKU or by its store's id, and what to set on it.
     *
     * @return array<string, array<mixed>>
     */
    public function getProducts(): array
    {
        return $this->products;
    }

    /**
     * Returns the enroller definitions keyed by recipe-local identifier. Each
     * names its places by the keys of the programs, distributors and
     * collaborator groups the recipe makes. Only a build with enrollers, on a
     * plan with them, makes any.
     *
     * @return array<string, array<mixed>>
     */
    public function getEnrollers(): array
    {
        return $this->enrollers;
    }

    /**
     * Returns the condition set definitions keyed by recipe-local identifier.
     * Each holds a name and up to three conditions, whose settings name the
     * programs, distributors and collaborator groups the recipe makes by
     * their keys. An enroller names one by `setKey`. Only a build with
     * condition sets, on a plan with them, makes any.
     *
     * @return array<string, array<mixed>>
     */
    public function getConditionSets(): array
    {
        return $this->conditionSets;
    }

    /**
     * The definition of one condition set by its recipe key, or null when the
     * recipe has none under that key.
     *
     * @return array<mixed>|null
     */
    public function getConditionSetDefinition(string $key): ?array
    {
        return $this->conditionSets[$key] ?? null;
    }

    /**
     * Returns the notification rule definitions keyed by recipe-local
     * identifier. Only Siren Cloud applies them.
     *
     * @return array<string, array<mixed>>
     */
    public function getNotifications(): array
    {
        return $this->notifications;
    }

    /**
     * A program's or distributor's definition with each trigger it names
     * passed through `$resolve`, which takes a trigger reference and gives
     * the id to save, or null to leave it out. Only a reference to one of the
     * recipe's own events, `customEvent:<key>`, is passed. Every other
     * trigger stays as it is.
     *
     * @param array<mixed> $definition
     * @param callable(string): ?string $resolve
     * @return array<mixed>
     */
    public static function withResolvedTriggers(array $definition, callable $resolve): array
    {
        if (!isset($definition['engagementTypes']) || !is_array($definition['engagementTypes'])) {
            return $definition;
        }

        $resolved = [];

        foreach ($definition['engagementTypes'] as $entry) {
            if (is_array($entry) && is_string($entry['type'] ?? null) && str_starts_with($entry['type'], self::CUSTOM_EVENT_PREFIX)) {
                $type = $resolve($entry['type']);

                if (!is_string($type)) {
                    continue;
                }

                $entry['type'] = $type;
            }

            $resolved[] = $entry;
        }

        $definition['engagementTypes'] = $resolved;

        return $definition;
    }

    /**
     * The org's own trigger events the recipe uses, by recipe-local key. A
     * program or distributor names one as `customEvent:<key>`.
     *
     * @return array<string, array<mixed>>
     */
    public function getCustomEvents(): array
    {
        return $this->customEvents;
    }

    /**
     * The records the site already has that the recipe refers to, keyed by
     * variable identifier, each with its `type`, `name` and optional `help`,
     * in recipe order ({@see RecipeVariables}).
     *
     * @return array<string, array<mixed>>
     */
    public function getVariables(): array
    {
        return $this->variables;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function getCollaboratorGroups(): array
    {
        return $this->collaboratorGroups;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function getCollaborators(): array
    {
        return $this->collaborators;
    }

    /**
     * @return array<int, array<mixed>>
     */
    public function getMappings(): array
    {
        return $this->mappings;
    }

    /**
     * @return array<string, mixed>
     */
    public function getTracking(): array
    {
        return $this->tracking;
    }

    /**
     * @return array<string, mixed>
     */
    public function getCommerce(): array
    {
        return $this->commerce;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * @return array<mixed>|null
     */
    public function getProgramDefinition(string $key): ?array
    {
        return $this->programs[$key] ?? null;
    }

    /**
     * @return array<mixed>|null
     */
    public function getProgramGroupDefinition(string $key): ?array
    {
        return $this->programGroups[$key] ?? null;
    }

    /**
     * @return array<mixed>|null
     */
    public function getDistributorDefinition(string $key): ?array
    {
        return $this->distributors[$key] ?? null;
    }

    /**
     * @return array<mixed>|null
     */
    public function getCollaboratorGroupDefinition(string $key): ?array
    {
        return $this->collaboratorGroups[$key] ?? null;
    }

    /**
     * @return array<mixed>|null
     */
    public function getCollaboratorDefinition(string $key): ?array
    {
        return $this->collaborators[$key] ?? null;
    }
}
