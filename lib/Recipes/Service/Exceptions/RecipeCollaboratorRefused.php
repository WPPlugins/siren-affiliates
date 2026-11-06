<?php

namespace Siren\Recipes\Service\Exceptions;

/**
 * Thrown while a recipe collaborator is written, when the entry can't be
 * applied as it stands, such as a referral code another collaborator holds.
 * The message is for the merchant, and the import's result shows it.
 * Everything written for the entry is undone.
 */
class RecipeCollaboratorRefused extends \RuntimeException
{
}
