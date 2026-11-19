<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Service\Services\ProgramRecipeVariableType;
use Siren\Recipes\Core\Events\RecipeVariableTypeRegistryInitiated;

/**
 * Registers {@see ProgramRecipeVariableType}, so a recipe may ask which
 * existing program one of its variables ties to wherever this domain ships.
 *
 * @implements CanHandle<RecipeVariableTypeRegistryInitiated>
 */
class RegisterProgramRecipeVariableType implements CanHandle
{
    public function __construct(protected ProgramRecipeVariableType $type)
    {
    }

    /**
     * @param RecipeVariableTypeRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addType($this->type);
    }
}
