<?php

namespace Siren\Notes\Core\Datastores;

use Siren\Vendor\Novatorius\Blueprint\BlueprintProcessor;
use Siren\Vendor\Novatorius\Blueprint\PlaceholderDefinition;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Datastores\Note\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Registries\NoteBlueprintRegistry;

class NoteBlueprintProvider
{
    protected NoteDatastore $notes;
    protected NoteSourceDatastore $noteSources;
    protected LoggerStrategy $logger;
    protected NoteBlueprintRegistry $registry;
    protected EventStrategy $events;
    private bool $registryInitiated = false;

    public function __construct(
        NoteDatastore         $notes,
        NoteSourceDatastore   $noteSources,
        LoggerStrategy        $logger,
        NoteBlueprintRegistry $registry,
        EventStrategy         $events
    )
    {
        $this->notes = $notes;
        $this->noteSources = $noteSources;
        $this->logger = $logger;
        $this->registry = $registry;
        $this->events = $events;
    }

    /**
     * Sets up the note registry.
     *
     * @return $this
     */
    private function initRegistry()
    {
        if (!$this->registryInitiated) {
            $this->events->broadcast(new NoteBlueprintRegistryInitiated($this->registry));
            $this->registryInitiated = true;
        }

        return $this;
    }

    /**
     * Locate the note blueprint by the key.
     *
     * @return (callable(array<string, mixed>): string)|null
     */
    public function getNoteBlueprint(string $key): ?callable
    {
        return $this->initRegistry()->registry->get($key);
    }

    /**
     * Return the raw template string for a blueprint key, with placeholder
     * tokens (e.g. `{obligationId}`) left unsubstituted so consumers can
     * render their own inline components.
     */
    public function getTemplate(string $key): ?string
    {
        $handler = $this->initRegistry()->registry->get($key);

        if (!$handler) {
            return null;
        }

        return $handler([]);
    }

    /**
     * Create a note content using the registered handler.
     *
     * This method is intended for runtime display of notes. The actual data should
     * already be stored in the database (e.g., in `notes` and `note_sources` tables).
     *
     * @param string $blueprintKey
     * @param array<string, mixed> $data
     * @return string
     *
     * @throws \InvalidArgumentException If the handler is not registered.
     */
    public function processNoteContent(string $blueprintKey, array $data): string
    {
        $handler = $this->initRegistry()->registry->get($blueprintKey);

        if (!$handler) {
            throw new \InvalidArgumentException(\esc_html("No handler registered for key '{$blueprintKey}'."));
        }

        $template = $handler($data);

        // Use BlueprintProcessor to process the template with placeholders.
        $definition = new PlaceholderDefinition('{', '}', $data);

        return (new BlueprintProcessor($template))
            ->processDefinition($definition)
            ->toString();
    }
}