<?php

namespace Siren\Recipes\Core\Models\Builders;

use Siren\Recipes\Core\Models\RecipePayload;

/**
 * Builder for constructing RecipePayload instances from any source.
 *
 * Provides a fluent interface for incrementally assembling recipe configuration
 * before producing an immutable RecipePayload value object.
 *
 * @see \Siren\Recipes\Core\Models\RecipePayload
 * @see \Siren\Programs\Core\Models\Builder\ProgramBuilder
 */
class RecipePayloadBuilder
{
    private ?string $name = null;
    private ?string $description = null;
    private ?string $recipeId = null;
    private int $version = 1;
    /** @var array<string, array<mixed>> */
    private array $programs = [];
    /** @var array<string, array<mixed>> */
    private array $programGroups = [];
    /** @var array<string, array<mixed>> */
    private array $distributors = [];
    /** @var array<string, array<mixed>> */
    private array $collaboratorGroups = [];
    /** @var array<string, array<mixed>> */
    private array $collaborators = [];
    /** @var array<int, array<mixed>> */
    private array $mappings = [];
    /** @var array<string, mixed> */
    private array $tracking = [];
    /** @var array<string, mixed> */
    private array $commerce = [];
    /** @var array<string, array<mixed>> */
    private array $currencies = [];
    /** @var array<string, array<mixed>> */
    private array $autofulfillers = [];
    /** @var array<string, array<mixed>> */
    private array $notifications = [];

    /** @var array<string, array<mixed>> */
    private array $enrollers = [];

    /** @var array<string, array<mixed>> */
    private array $conditionSets = [];

    /** @var array<string, array<mixed>> */
    private array $products = [];

    /** @var array<string, array<mixed>> */
    private array $customEvents = [];

    /** @var array<string, array<mixed>> */
    private array $variables = [];

    /**
     * Sets the recipe name.
     *
     * @param string $name The recipe name.
     * @return $this
     */
    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Sets the recipe description.
     *
     * @param string $description The recipe description.
     * @return $this
     */
    public function setDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Sets the Beacon recipe ID.
     *
     * @param string $recipeId The Beacon recipe identifier.
     * @return $this
     */
    public function setRecipeId(string $recipeId): self
    {
        $this->recipeId = $recipeId;

        return $this;
    }

    /**
     * Sets the schema version for the recipe.
     *
     * @param int $version The schema version.
     * @return $this
     */
    public function setVersion(int $version): self
    {
        $this->version = $version;

        return $this;
    }

    /**
     * Adds a program definition to the recipe under the given key.
     *
     * @param string $key The program identifier.
     * @param array{name: string, description: string, incentiveType: string, incentiveResolverType: string, units: string, status: string, incentiveAmount: int, engagementTypes: array|null, transactionCompilers: array|null} $definition The program definition.
     * @return $this
     */
    public function addProgram(string $key, array $definition): self
    {
        $this->programs[$key] = $definition;

        return $this;
    }

    /**
     * Adds a program group definition to the recipe under the given key.
     *
     * @param string $key The program group identifier.
     * @param array{name: string, description: string, sorter: string, programs: string[]} $definition The program group definition.
     * @return $this
     */
    public function addProgramGroup(string $key, array $definition): self
    {
        $this->programGroups[$key] = $definition;

        return $this;
    }

    /**
     * Adds a distributor definition to the recipe under the given key.
     *
     * @param string $key The distributor identifier.
     * @param array{name: string, description: string, distributionResolver: string, distributionPoolResolver: string, status: string, units: string, schedule: array|null} $definition The distributor definition.
     * @return $this
     */
    public function addDistributor(string $key, array $definition): self
    {
        $this->distributors[$key] = $definition;

        return $this;
    }

    /**
     * Adds a collaborator group definition to the recipe under the given key.
     *
     * @param string $key The recipe-local collaborator group identifier.
     * @param array{name: string, description: string, structure: string, members?: array} $definition The collaborator group definition.
     * @return $this
     */
    public function addCollaboratorGroup(string $key, array $definition): self
    {
        $this->collaboratorGroups[$key] = $definition;

        return $this;
    }

    /**
     * Adds a collaborator definition to the recipe under the given key.
     *
     * @param string $key The recipe-local collaborator identifier.
     * @param array<mixed> $definition The collaborator definition (email, status, aliases, bindings, ...).
     * @return $this
     */
    public function addCollaborator(string $key, array $definition): self
    {
        $this->collaborators[$key] = $definition;

        return $this;
    }

    /**
     * Adds a cross-system mapping entry.
     *
     * @param array<mixed> $mapping The mapping (localType, localKey, externalType, externalId).
     * @return $this
     */
    public function addMapping(array $mapping): self
    {
        $this->mappings[] = $mapping;

        return $this;
    }

    /**
     * Sets the tracking settings stanza (site-wide attribution settings).
     *
     * @param array<string, mixed> $tracking
     * @return $this
     */
    public function setTracking(array $tracking): self
    {
        $this->tracking = $tracking;

        return $this;
    }

    /**
     * Sets the commerce settings stanza (site-wide commerce settings).
     *
     * @param array<string, mixed> $commerce
     * @return $this
     */
    public function setCommerce(array $commerce): self
    {
        $this->commerce = $commerce;

        return $this;
    }

    /**
     * Adds a custom currency definition to the recipe under the given key.
     *
     * @param string $key The currency identifier.
     * @param array{code: string, name: string, symbol: string, symbolPosition: string, exchangeRate: int} $definition
     * @return $this
     */
    public function addCurrency(string $key, array $definition): self
    {
        $this->currencies[$key] = $definition;

        return $this;
    }

    /**
     * Adds an autofulfiller definition to the recipe under the given key.
     *
     * @param string $key The autofulfiller identifier.
     * @param array{currency: string, method: string} $definition
     * @return $this
     */
    public function addAutofulfiller(string $key, array $definition): self
    {
        $this->autofulfillers[$key] = $definition;

        return $this;
    }

    /**
     * Adds a notification rule definition to the recipe under the given key.
     *
     * @param string $key The recipe-local notification identifier.
     * @param array<mixed> $definition The rule (event, audience, subject, body, enabled, customAddress, name, description).
     * @return $this
     */
    public function addNotification(string $key, array $definition): self
    {
        $this->notifications[$key] = $definition;

        return $this;
    }

    /**
     * Adds an enroller definition to the recipe under the given key.
     *
     * @param string $key The recipe-local enroller identifier.
     * @param array<mixed> $definition The enroller, with its places named by recipe keys.
     * @return $this
     */
    public function addEnroller(string $key, array $definition): self
    {
        $this->enrollers[$key] = $definition;

        return $this;
    }

    /**
     * Adds a condition set definition to the recipe under the given key.
     *
     * @param string $key The recipe-local condition set identifier.
     * @param array<mixed> $definition The set, with the records its conditions name given by recipe keys.
     * @return $this
     */
    public function addConditionSet(string $key, array $definition): self
    {
        $this->conditionSets[$key] = $definition;

        return $this;
    }

    /**
     * Adds one of the org's own trigger events under the given key.
     *
     * @param string $key The recipe-local event identifier.
     * @param array<mixed> $definition The event (name, description, fieldSchema).
     * @return $this
     */
    public function addCustomEvent(string $key, array $definition): self
    {
        $this->customEvents[$key] = $definition;

        return $this;
    }

    /**
     * Adds a product definition to the recipe under the given key.
     *
     * @param array<mixed> $definition How to find the product, and what to set on it.
     * @return $this
     */
    public function addProduct(string $key, array $definition): self
    {
        $this->products[$key] = $definition;

        return $this;
    }

    /**
     * Adds a variable, a record the site already has that the person importing
     * the recipe chooses, under its identifier
     * ({@see \Siren\Recipes\Core\Models\RecipeVariables}).
     *
     * @param string $key The variable identifier other stanzas name.
     * @param array<mixed> $definition Its `type`, `name` and optional `help`.
     * @return $this
     */
    public function addVariable(string $key, array $definition): self
    {
        $this->variables[$key] = $definition;

        return $this;
    }

    /**
     * Builds and returns the RecipePayload from the accumulated configuration.
     *
     * Validates builder state before constructing the payload.
     *
     * @return RecipePayload
     * @throws \InvalidArgumentException If required fields are missing or invalid.
     */
    public function build(): RecipePayload
    {
        $this->validate();

        return new RecipePayload(
            $this->name ?? '',
            $this->description ?? '',
            $this->programs,
            $this->programGroups,
            $this->distributors,
            $this->version,
            $this->recipeId,
            $this->collaboratorGroups,
            $this->collaborators,
            $this->mappings,
            $this->tracking,
            $this->commerce,
            $this->currencies,
            $this->autofulfillers,
            $this->notifications,
            $this->products,
            $this->customEvents,
            $this->enrollers,
            $this->variables,
            $this->conditionSets
        );
    }

    /**
     * Validates the builder state before constructing the payload.
     *
     * @return void
     * @throws \InvalidArgumentException If validation fails.
     */
    private function validate(): void
    {
        if ($this->version < 1) {
            throw new \InvalidArgumentException('Recipe version must be at least 1.');
        }
    }
}
