<?php

namespace Siren\Recipes\Core\Models;

/**
 * Collaborator bindings in the recipe's shape, gathered per collaborator id.
 */
final class RecipeCollaboratorBindings
{
    /** @var array<int, list<array{targetType: string, targetKey: string}>> */
    private array $bindings = [];

    public function add(int $collaboratorId, string $targetType, string $targetKey): void
    {
        $this->bindings[$collaboratorId][] = ['targetType' => $targetType, 'targetKey' => $targetKey];
    }

    /**
     * @return array<int, list<array{targetType: string, targetKey: string}>> collaboratorId => bindings
     */
    public function all(): array
    {
        return $this->bindings;
    }
}
