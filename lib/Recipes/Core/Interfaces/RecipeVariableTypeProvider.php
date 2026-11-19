<?php

namespace Siren\Recipes\Core\Interfaces;

/**
 * The recipe variable types this build holds.
 *
 * @see RecipeVariableType
 */
interface RecipeVariableTypeProvider
{
    /** The type with this id, or null when no loaded domain registered it. */
    public function get(string $id): ?RecipeVariableType;

    /**
     * Every registered type id.
     *
     * @return list<string>
     */
    public function getKeys(): array;
}
