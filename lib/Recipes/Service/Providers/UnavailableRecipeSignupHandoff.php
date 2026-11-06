<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Recipes\Core\Interfaces\RecipeSignupHandoff;
use Siren\Users\Core\Interfaces\OrgRegistrationPreparation;

/** Signup accepts a recipe only where its receiver is registered. */
final class UnavailableRecipeSignupHandoff implements RecipeSignupHandoff
{
    public function resolve(string $token): OrgRegistrationPreparation
    {
        throw new \RuntimeException('Recipe signup is unavailable.');
    }
}
