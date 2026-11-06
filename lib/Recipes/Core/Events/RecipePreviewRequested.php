<?php

namespace Siren\Recipes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Models\RecipePayload;
use Siren\Recipes\Core\Models\RecipePreviewSection;

/**
 * Mutable event broadcast by {@see \Siren\Recipes\Service\Services\RecipePreviewBuilder}
 * so each domain can contribute its own section to the preview output
 * without the builder hard-coding a list of stanzas.
 *
 * Listeners inspect {@see $payload}, build a {@see RecipePreviewSection}
 * summarising what would be created for their domain, and append via
 * {@see addSection}.
 *
 * A domain can also say something about one entry of a stanza, by its
 * recipe key: a problem that keeps it from applying as it stands, a notice
 * worth reading, or a detail such as whether it matches a record that
 * exists. It can add a detail to a whole stanza too. The builder puts these
 * on the stanza's section, under `entries` and beside its counts, whichever
 * domain added the section, so domains need not run in any order.
 */
final class RecipePreviewRequested implements Event
{
    /** @var list<RecipePreviewSection> */
    protected array $sections = [];

    /** @var \ArrayObject<string, array<string, array<string, mixed>>> What was said about each entry, by stanza and recipe key. */
    protected readonly \ArrayObject $entries;

    /** @var \ArrayObject<string, array<string, mixed>> Details on whole sections, by stanza. */
    protected readonly \ArrayObject $sectionDetails;

    public function __construct(
        public readonly RecipePayload $payload,
    ) {
        /** @var \ArrayObject<string, array<string, array<string, mixed>>> $entries */
        $entries = new \ArrayObject();
        $this->entries = $entries;
        /** @var \ArrayObject<string, array<string, mixed>> $details */
        $details = new \ArrayObject();
        $this->sectionDetails = $details;
    }

    public function addSection(RecipePreviewSection $section): void
    {
        $this->sections[] = $section;
    }

    /**
     * @return list<RecipePreviewSection>
     */
    public function getSections(): array
    {
        return $this->sections;
    }

    /**
     * Notes a problem that keeps one entry from applying as it stands, in
     * words a merchant reads.
     */
    public function addEntryProblem(string $stanza, string $key, string $field, string $message): void
    {
        $this->append($stanza, $key, 'problems', ['field' => $field, 'message' => $message]);
    }

    /**
     * Notes something about one entry worth reading that doesn't stop it.
     */
    public function addEntryNotice(string $stanza, string $key, string $field, string $message): void
    {
        $this->append($stanza, $key, 'notices', ['field' => $field, 'message' => $message]);
    }

    /**
     * Sets a detail on one entry, such as whether it matches a record.
     */
    public function setEntryDetail(string $stanza, string $key, string $name, mixed $value): void
    {
        $entries = $this->entries[$stanza] ?? [];
        $entries[$key] = $this->blank($entries[$key] ?? null);
        $entries[$key][$name] = $value;
        $this->entries->offsetSet($stanza, $entries);
    }

    /**
     * Sets a detail on a whole stanza's section.
     */
    public function setSectionDetail(string $stanza, string $name, mixed $value): void
    {
        $details = $this->sectionDetails[$stanza] ?? [];
        $details[$name] = $value;
        $this->sectionDetails->offsetSet($stanza, $details);
    }

    /**
     * What was said about each entry of a stanza, by recipe key.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getEntries(string $stanza): array
    {
        return $this->entries[$stanza] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getSectionDetails(string $stanza): array
    {
        return $this->sectionDetails[$stanza] ?? [];
    }

    /**
     * @param array{field: string, message: string} $item
     */
    protected function append(string $stanza, string $key, string $list, array $item): void
    {
        $entries = $this->entries[$stanza] ?? [];
        $entry = $this->blank($entries[$key] ?? null);
        /** @var list<array{field: string, message: string}> $items */
        $items = $entry[$list];
        $items[] = $item;
        $entry[$list] = $items;
        $entries[$key] = $entry;
        $this->entries->offsetSet($stanza, $entries);
    }

    /**
     * @param array<string, mixed>|null $entry
     * @return array<string, mixed>
     */
    protected function blank(?array $entry): array
    {
        return ($entry ?? []) + ['problems' => [], 'notices' => []];
    }

    public static function getId(): string
    {
        return 'recipe_preview_requested';
    }
}
