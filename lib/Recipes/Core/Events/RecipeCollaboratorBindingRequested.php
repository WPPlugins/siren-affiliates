<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Models\Collaborator;

/**
 * Broadcast for each binding of a recipe collaborator to a record the
 * Recipes domain does not bind itself, such as a distributor or a
 * collaborator group.
 *
 * The binding names its record one of two ways: by the key of a record the
 * recipe created ({@see getTargetKey()}), or by the ID of a record that
 * already exists ({@see getTargetId()}). The feature that owns the target
 * type binds the collaborator to it, and checks that a record named by ID
 * exists here, since the ID came from outside. When it can't bind, it says
 * why through {@see refuse()}, and the import's result shows it on the
 * collaborator.
 *
 * It runs inside the collaborator's unit of work, so a failure undoes the
 * whole collaborator. A duplicate binding may throw DuplicateEntryException,
 * which counts as already bound.
 */
final class RecipeCollaboratorBindingRequested implements Event
{
    /** @var \ArrayObject<int, string> Why the binding was not made, when it was not. */
    private readonly \ArrayObject $refusals;

    public function __construct(
        private readonly Collaborator $collaborator,
        private readonly string $targetType,
        private readonly ?string $targetKey,
        private readonly RecipeApplyRequested $apply,
        private readonly ?int $targetId = null
    ) {
        /** @var \ArrayObject<int, string> $refusals */
        $refusals = new \ArrayObject();
        $this->refusals = $refusals;
    }

    public function getCollaborator(): Collaborator
    {
        return $this->collaborator;
    }

    public function getTargetType(): string
    {
        return $this->targetType;
    }

    /**
     * The recipe key of the record to bind, or null when the binding names
     * an existing record by ID.
     */
    public function getTargetKey(): ?string
    {
        return $this->targetKey;
    }

    /**
     * The ID of an existing record to bind, or null when the binding names
     * a record the recipe created.
     */
    public function getTargetId(): ?int
    {
        return $this->targetId;
    }

    /**
     * The ID of the record to bind: the existing record the binding names,
     * or the one the recipe created under its key, through the given lookup.
     *
     * @param callable(string): ?int $idForKey
     */
    public function resolveTargetId(callable $idForKey): ?int
    {
        if ($this->targetId !== null) {
            return $this->targetId;
        }

        return $this->targetKey === null ? null : $idForKey($this->targetKey);
    }

    /**
     * The apply this binding is part of, which maps recipe keys to the ids of
     * the records it created.
     */
    public function getApply(): RecipeApplyRequested
    {
        return $this->apply;
    }

    /**
     * Notes that the binding was not made, in words a merchant reads.
     */
    public function refuse(string $reason): void
    {
        $this->refusals[] = $reason;
    }

    /**
     * @return list<string>
     */
    public function getRefusals(): array
    {
        return array_values($this->refusals->getArrayCopy());
    }

    public static function getId(): string
    {
        return 'recipe_collaborator_binding_requested';
    }
}
