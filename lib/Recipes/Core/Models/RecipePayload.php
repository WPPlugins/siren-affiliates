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
        array   $products = []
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
