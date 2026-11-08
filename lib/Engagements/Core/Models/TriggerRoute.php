<?php

namespace Siren\Engagements\Core\Models;

/**
 * One real way to make an event happen from outside Siren.
 *
 * An outbound webhook is never one of these. It tells a merchant's server what
 * happened, and triggers nothing.
 */
final class TriggerRoute
{
    /** `POST /event/{slug}`, from the merchant's server. */
    public const INGEST = 'ingest';
    /** `POST /track/visit`, from a visitor's browser. */
    public const BROWSER = 'browser';
    /** Something the merchant connects or adds once, with no code of their own to call. */
    public const SETUP = 'setup';

    /**
     * @param string $key Stable id of this route on this event.
     * @param string $kind One of the constants above.
     * @param list<string> $editions The editions it works on, as {@see \Siren\Engagements\Core\Interfaces\InstalledEdition} names them.
     * @param string $label What it is, in a few words.
     * @param string $summary What it does and what it needs.
     * @param string|null $slug The ingest slug, for {@see self::INGEST}.
     * @param array<string, mixed>|null $payload A real example body, for {@see self::INGEST} and {@see self::BROWSER}.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $kind,
        public readonly array $editions,
        public readonly string $label,
        public readonly string $summary,
        public readonly ?string $slug = null,
        public readonly ?array $payload = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(string $edition): array
    {
        return [
            'key' => $this->key,
            'kind' => $this->kind,
            'editions' => $this->editions,
            'availableHere' => in_array($edition, $this->editions, true),
            'label' => $this->label,
            'summary' => $this->summary,
            'slug' => $this->slug,
            'payload' => $this->payload,
        ];
    }
}
