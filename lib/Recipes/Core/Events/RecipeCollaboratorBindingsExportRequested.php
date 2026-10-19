<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Models\RecipeCollaboratorBindings;

/**
 * Broadcast once per recipe export, so a feature that binds collaborators to
 * its own records, such as distributors, adds those bindings to the exported
 * collaborators. Program bindings are the Recipes domain's own.
 *
 * Each binding is in the recipe's shape, with the target named by the key the
 * export gives that record, so the export round-trips through
 * {@see RecipeCollaboratorBindingRequested}.
 */
final class RecipeCollaboratorBindingsExportRequested implements Event
{
    private readonly RecipeCollaboratorBindings $bindings;

    public function __construct()
    {
        $this->bindings = new RecipeCollaboratorBindings();
    }

    public function addBinding(int $collaboratorId, string $targetType, string $targetKey): void
    {
        $this->bindings->add($collaboratorId, $targetType, $targetKey);
    }

    /**
     * @return array<int, list<array{targetType: string, targetKey: string}>> collaboratorId => bindings
     */
    public function getBindings(): array
    {
        return $this->bindings->all();
    }

    public static function getId(): string
    {
        return 'recipe_collaborator_bindings_export_requested';
    }
}
