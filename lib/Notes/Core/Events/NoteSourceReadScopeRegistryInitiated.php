<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Registries\NoteSourceReadScopeRegistry;

/**
 * Broadcast the first time a notes route asks which records of a type the
 * request may read the activity of. A module whose records are visible to
 * only some members calls {@see addScope()} for its sourceType.
 *
 * @see \Siren\Notes\Core\Services\NoteSourceReadScope
 */
final class NoteSourceReadScopeRegistryInitiated implements Event
{
    public function __construct(protected readonly NoteSourceReadScopeRegistry $registry)
    {
    }

    /**
     * @param callable(): (int[]|null) $scope Returns the readable ids, or null when all are readable.
     */
    public function addScope(string $sourceType, callable $scope): void
    {
        $this->registry->set($sourceType, $scope);
    }

    public static function getId(): string
    {
        return 'note_source_read_scope_registry_initiated';
    }
}
