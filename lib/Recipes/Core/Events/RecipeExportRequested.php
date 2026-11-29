<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Mutable event broadcast by {@see \Siren\Recipes\Service\Services\RecipeExportBuilder}
 * so each domain can contribute its own stanza to the export output without
 * the builder hard-coding a list of stanzas.
 *
 * Two modes:
 *   - `$sizesOnly = false` (default): listeners enumerate rows and call
 *     {@see addStanza} with the serialized block.
 *   - `$sizesOnly = true`: listeners call {@see setSize} with a row count
 *     only — used by the UI to warn before triggering a large download.
 *
 * Listeners should check {@see wants} first to short-circuit when the
 * request's `include` filter doesn't cover their stanza.
 */
final class RecipeExportRequested implements Event
{
    /** @var array<string, mixed> */
    protected array $stanzas = [];

    /** @var array<string, int> */
    protected array $sizes = [];

    /** @var \ArrayObject<string, list<array{id: int, name: string, reason: string}>> */
    protected readonly \ArrayObject $skipped;

    /**
     * Trigger ids that mean something only in this org, and the recipe
     * reference each one leaves as.
     *
     * @var \ArrayObject<string, string>
     */
    protected readonly \ArrayObject $triggerReferences;

    /**
     * Records a stanza named by key, by that key.
     *
     * @var \ArrayObject<string, array{type: string, id: int}>
     */
    protected readonly \ArrayObject $recordReferences;

    /**
     * Work a contributor leaves until every stanza is in.
     *
     * @var \ArrayObject<int, callable(self): void>
     */
    protected readonly \ArrayObject $finishers;

    /**
     * @param list<string> $include Empty list = include every stanza.
     */
    public function __construct(
        public readonly array $include = [],
        public readonly bool $sizesOnly = false,
    ) {
        /** @var \ArrayObject<string, string> $references */
        $references = new \ArrayObject();
        $this->triggerReferences = $references;
        /** @var \ArrayObject<string, array{type: string, id: int}> $records */
        $records = new \ArrayObject();
        $this->recordReferences = $records;
        /** @var \ArrayObject<string, list<array{id: int, name: string, reason: string}>> $skipped */
        $skipped = new \ArrayObject();
        $this->skipped = $skipped;
        /** @var \ArrayObject<int, callable(self): void> $finishers */
        $finishers = new \ArrayObject();
        $this->finishers = $finishers;
    }

    /**
     * Leaves work until every listener has added its stanza, such as a
     * stanza that names other stanzas' records and must leave out an entry
     * whose record the export doesn't carry. Listeners run in the order
     * their modules load, so a contributor can't count on the stanzas it
     * names being in yet. {@see \Siren\Recipes\Service\Services\RecipeExportBuilder}
     * runs each, in the order given, once the broadcast is over.
     *
     * @param callable(self): void $finisher
     */
    public function finishWith(callable $finisher): void
    {
        $this->finishers->append($finisher);
    }

    /**
     * Runs the work left with {@see finishWith()}, each once.
     */
    public function finish(): void
    {
        $finishers = $this->finishers->getArrayCopy();
        $this->finishers->exchangeArray([]);

        foreach ($finishers as $finisher) {
            $finisher($this);
        }
    }

    public function wants(string $stanza): bool
    {
        return $this->include === [] || in_array($stanza, $this->include, true);
    }

    public function addStanza(string $key, mixed $data): void
    {
        $this->stanzas[$key] = $data;
    }

    /**
     * Says a trigger id that means something only in this org, such as one of
     * its own events, leaves in the recipe as another reference. The export
     * renames it in every program and distributor, whichever domain added
     * them, once every stanza is in.
     */
    public function referTriggerAs(string $triggerId, string $reference): void
    {
        $this->triggerReferences[$triggerId] = $reference;
    }

    /**
     * @return array<string, string>
     */
    public function getTriggerReferences(): array
    {
        return $this->triggerReferences->getArrayCopy();
    }

    /**
     * Says a stanza names a record of this site under a key, such as a
     * distributor's program limit naming program 12 as `program_12`. Once
     * every stanza is in, {@see \Siren\Recipes\Service\Services\RecipeExportBuilder}
     * writes a variable for each such key the export's own stanza for that
     * type does not hold, named after the record, so the export imports
     * again with the person choosing the record.
     *
     * Only a distributor's program limit calls it, since that is the one
     * place a variable may be named. A program group's member list keeps
     * writing `program_<id>` with no variable, as it does today.
     *
     * The name is the record's own, cut to the schema's 255 characters, or
     * "Program 12" style text when it is blank after trimming.
     *
     * @param string $type A variable type, such as {@see \Siren\Recipes\Core\Models\RecipeVariables::TYPE_PROGRAM}.
     * @param string $key The key the stanza wrote.
     * @param int $id The record the key stands for.
     */
    public function referToRecord(string $type, string $key, int $id): void
    {
        $this->recordReferences[$key] = ['type' => $type, 'id' => $id];
    }

    /**
     * Every record a stanza referred to, by the key it wrote, each once.
     *
     * @return array<string, array{type: string, id: int}>
     */
    public function getRecordReferences(): array
    {
        return $this->recordReferences->getArrayCopy();
    }

    public function setSize(string $key, int $count): void
    {
        $this->sizes[$key] = $count;
    }

    /**
     * @return array<string, mixed>
     */
    public function getStanzas(): array
    {
        return $this->stanzas;
    }

    /**
     * @return array<string, int>
     */
    public function getSizes(): array
    {
        return $this->sizes;
    }

    /**
     * Notes a record a contributor left out of the export on purpose, so the
     * person exporting is told. AddProgramsToRecipeExport records each draft,
     * with reason `draft`.
     */
    public function addSkipped(string $stanza, int $id, string $name, string $reason): void
    {
        $list = $this->skipped->offsetExists($stanza) ? $this->skipped->offsetGet($stanza) : [];
        $list[] = ['id' => $id, 'name' => $name, 'reason' => $reason];
        $this->skipped->offsetSet($stanza, $list);
    }

    /**
     * @return array<string, list<array{id: int, name: string, reason: string}>> Keyed by stanza.
     */
    public function getSkipped(): array
    {
        return $this->skipped->getArrayCopy();
    }

    public static function getId(): string
    {
        return 'recipe_export_requested';
    }
}
