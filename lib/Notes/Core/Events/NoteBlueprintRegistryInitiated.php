<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Registries\NoteBlueprintRegistry;

class NoteBlueprintRegistryInitiated implements Event
{
    protected NoteBlueprintRegistry $registry;

    public function __construct(NoteBlueprintRegistry $registry)
    {
        $this->registry = $registry;
    }

    /**
     * Removes a note blueprint from the registry by its identifier.
     *
     * Deletes the note blueprint registered under the specified ID, preventing it from being available for creation or resolution.
     *
     * @param string $id The identifier of the note blueprint to remove
     * @return void
     * @see NoteBlueprintRegistry::delete()
     */
    public function deleteNote(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a note blueprint resolver in the registry under the specified field identifier.
     *
     * The resolver receives a data array and returns a template string with {placeholder} tokens.
     *
     * @param string $field The field identifier to register the note blueprint under.
     * @param callable(array<string, mixed>): string $resolver Returns a template string with placeholder tokens.
     * @return void
     * @see NoteBlueprintRegistry::set()
     * @see \Siren\Notes\Core\Datastores\NoteBlueprintProvider::processNoteContent()
     */
    public function addNote(string $field, callable $resolver): void
    {
        $this->registry->set($field, $resolver);
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'note_registry_initiated';
    }

}