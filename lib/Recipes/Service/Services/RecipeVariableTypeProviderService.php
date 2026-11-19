<?php

namespace Siren\Recipes\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Recipes\Core\Events\RecipeVariableTypeRegistryInitiated;
use Siren\Recipes\Core\Interfaces\RecipeVariableType;
use Siren\Recipes\Core\Interfaces\RecipeVariableTypeProvider;
use Siren\Recipes\Core\Registries\RecipeVariableTypeRegistry;

/**
 * Broadcasts {@see RecipeVariableTypeRegistryInitiated} the first time it is
 * asked, then answers from the registry for the rest of the request, as
 * {@see \Siren\Programs\Service\Services\PostConversionActionStrategyProvider}
 * does for its registry.
 */
class RecipeVariableTypeProviderService implements RecipeVariableTypeProvider
{
    protected bool $registryInitiated = false;

    public function __construct(
        protected RecipeVariableTypeRegistry $registry,
        protected EventStrategy $events
    ) {
    }

    public function get(string $id): ?RecipeVariableType
    {
        $type = $this->initRegistry()->registry->get($id);

        return $type instanceof RecipeVariableType ? $type : null;
    }

    /**
     * @return list<string>
     */
    public function getKeys(): array
    {
        return array_values(array_map('strval', $this->initRegistry()->registry->getKeys()));
    }

    /**
     * Lets each loaded domain register its types, once per request.
     */
    protected function initRegistry(): self
    {
        if (!$this->registryInitiated) {
            $this->registryInitiated = true;
            $this->events->broadcast(new RecipeVariableTypeRegistryInitiated($this->registry));
        }

        return $this;
    }
}
