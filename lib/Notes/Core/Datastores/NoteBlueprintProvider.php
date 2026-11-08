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
use Siren\Notes\Core\Support\NoteDetails;
use Siren\Notes\Core\Support\NoteDisplayWords;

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
     * Locate the note blueprint by the key, or by stored content that carries
     * details after its key ({@see NoteDetails}).
     *
     * @return (callable(array<string, mixed>): string)|null
     */
    public function getNoteBlueprint(string $key): ?callable
    {
        return $this->initRegistry()->registry->get(NoteDetails::keyOf($key));
    }

    /**
     * Return the raw template string for a blueprint key, with placeholder
     * tokens (e.g. `{obligationId}`) left unsubstituted so consumers can
     * render their own inline components.
     *
     * @param array<string, mixed> $wording Anything the note's linked records say that changes its words rather than filling a placeholder.
     */
    public function getTemplate(string $key, array $wording = []): ?string
    {
        $handler = $this->initRegistry()->registry->get(NoteDetails::keyOf($key));

        if (!$handler) {
            return null;
        }

        // A blueprint may word itself by the details stored with the note, so
        // an older note, which has none, gets the wording it was written with.
        return $handler($wording + NoteDetails::detailsOf($key));
    }

    /**
     * Create a note content using the registered handler.
     *
     * This method is intended for runtime display of notes. The actual data should
     * already be stored in the database (e.g., in `notes` and `note_sources` tables).
     *
     * Stored content may carry details after its key ({@see NoteDetails}).
     * They fill any placeholder the data left empty, and never replace a
     * value the data holds. A note stores no personal data, so the names and
     * addresses of the people it names arrive in the data, read from the
     * records the note links. {@see NoteDisplayWords} words the people whose
     * records are gone.
     *
     * @param string $blueprintKey The blueprint key, or a note's stored content.
     * @param array<string, mixed> $data
     * @return string
     *
     * @throws \InvalidArgumentException If the handler is not registered.
     */
    public function processNoteContent(string $blueprintKey, array $data): string
    {
        $key = NoteDetails::keyOf($blueprintKey);
        $handler = $this->initRegistry()->registry->get($key);

        if (!$handler) {
            throw new \InvalidArgumentException(\esc_html("No handler registered for key '{$key}'."));
        }

        $data += NoteDetails::detailsOf($blueprintKey);

        $template = $handler($data);

        // A person the note names whose record cannot be found reads a
        // neutral phrase, never a bare placeholder.
        $data = NoteDisplayWords::withFallbacks($data, $template);

        // Use BlueprintProcessor to process the template with placeholders.
        $definition = new PlaceholderDefinition('{', '}', $data);

        return (new BlueprintProcessor($template))
            ->processDefinition($definition)
            ->toString();
    }
}