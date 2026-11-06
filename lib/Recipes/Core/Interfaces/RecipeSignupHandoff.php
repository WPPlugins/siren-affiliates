<?php

namespace Siren\Recipes\Core\Interfaces;

use Siren\Users\Core\Interfaces\OrgRegistrationPreparation;

/** Resolves a signed recipe before signup and keeps it under the new tenant. */
interface RecipeSignupHandoff
{
    public function resolve(string $token): OrgRegistrationPreparation;
}
