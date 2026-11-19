<?php

namespace Siren\Recipes\Core\Interfaces;

use Siren\Recipes\Core\Events\RecipeApplyRequested;

/**
 * Makes or finds the events of the org's own a recipe brings, and tells the
 * import the trigger id each got, so its programs and distributors can name
 * them.
 *
 * Only Siren Cloud has such events. Elsewhere the import runs with a stand-in
 * that makes none, and the programs and distributors that name one are made
 * without it.
 */
interface RecipeOwnTriggers
{
    public function apply(RecipeApplyRequested $event): void;
}
