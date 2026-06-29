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

    /**
     * @param list<string> $include Empty list = include every stanza.
     */
    public function __construct(
        public readonly array $include = [],
        public readonly bool $sizesOnly = false,
    ) {
    }

    public function wants(string $stanza): bool
    {
        return $this->include === [] || in_array($stanza, $this->include, true);
    }

    public function addStanza(string $key, mixed $data): void
    {
        $this->stanzas[$key] = $data;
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

    public static function getId(): string
    {
        return 'recipe_export_requested';
    }
}
