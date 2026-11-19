<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Interfaces\RecipeVariableType;
use Siren\Recipes\Core\Registries\RecipeVariableTypeRegistry;

/**
 * Broadcast the first time anything asks which recipe variable types exist.
 * The domain that keeps a kind of record registers its type here: Programs
 * registers `program`, and ProgramGroups registers `programGroup`.
 */
final class RecipeVariableTypeRegistryInitiated implements Event
{
    public function __construct(protected readonly RecipeVariableTypeRegistry $registry)
    {
    }

    /**
     * Registers a type under its id. The listener receives the type by
     * constructor injection, and listeners only resolve when this event
     * broadcasts, so a type is still built only once a request asks for one.
     */
    public function addType(RecipeVariableType $type): void
    {
        $this->registry->set($type::getId(), fn() => $type);
    }

    public static function getId(): string
    {
        return 'recipe_variable_type_registry_initiated';
    }
}
