<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Broadcast for each binding of a recipe collaborator to a record the
 * Recipes domain does not bind itself, such as a distributor.
 *
 * The feature that owns the target type binds the collaborator to the record
 * the recipe created under the target key. It runs inside the collaborator's
 * unit of work, so a failure undoes the whole collaborator. A duplicate
 * binding may throw DuplicateEntryException, which counts as already bound.
 */
final class RecipeCollaboratorBindingRequested implements Event
{
    public function __construct(
        private readonly Collaborator $collaborator,
        private readonly string $targetType,
        private readonly string $targetKey,
        private readonly RecipeApplyRequested $apply
    ) {
    }

    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    public function getTargetType(): string
    {
        return $this->targetType;
    }

    public function getTargetKey(): string
    {
        return $this->targetKey;
    }

    /**
     * The apply this binding is part of, which maps recipe keys to the ids of
     * the records it created.
     */
    public function getApply(): RecipeApplyRequested
    {
        return $this->apply;
    }

    public static function getId(): string
    {
        return 'recipe_collaborator_binding_requested';
    }
}
