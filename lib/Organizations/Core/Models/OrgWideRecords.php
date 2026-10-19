<?php

namespace Siren\Organizations\Core\Models;

/**
 * Access marker for reading ORG-WIDE record lists.
 *
 * Holding Read on a domain model means "this surface may show you that
 * kind of record" — it says nothing about WHOSE records. Collaborators
 * hold Read on their portal models (obligations, engagements, their own
 * profile) precisely so the self-scoped portal surfaces work, which
 * means a per-model Read check can never distinguish an org operator
 * from an owner-bound collaborator.
 *
 * This marker is that distinction: staff roles hold it, owner-bound
 * roles never do. {@see \Siren\Core\Service\Middlewares\AutoFilterByOwnerMiddleware}
 * checks it to decide between "unrestricted list" and "forced self
 * filter", following the same access-marker idiom as
 * {@see \Siren\Utilities\Core\Models\UtilitiesAccess} and
 * {@see \Siren\Recipes\Core\Models\RecipeAccess}.
 */
final class OrgWideRecords
{
}
