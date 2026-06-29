<?php

namespace Siren\Recipes\Core\Models;

/**
 * Authorization target for Recipe REST endpoints. A zero-shape marker
 * class the auth policy evaluator matches roles against so recipe
 * import/export access can be granted or revoked independently of
 * program, collaborator, or other domain models.
 *
 * `ActionTypes::Read` gates export, fetch, preview, list-imports, and
 * get-import; `ActionTypes::Create` gates applying a recipe, which
 * creates programs, groups, distributors, collaborators, tracking
 * settings, and commerce settings — a config-clone that should only
 * run for administrators and platform managers. Program and collaborator
 * capabilities deliberately do not imply recipe access.
 */
final class RecipeAccess
{
}
