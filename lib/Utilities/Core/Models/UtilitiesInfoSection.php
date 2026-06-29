<?php

namespace Siren\Utilities\Core\Models;

/**
 * One labelled section of a {@see UtilitiesInfo} payload.
 *
 * Rows are freeform key→value pairs so each
 * {@see \Siren\Utilities\Core\Interfaces\UtilitiesInfoContributor} can surface
 * whatever diagnostic shape it needs.
 */
final class UtilitiesInfoSection
{
    public readonly string $key;
    public readonly string $label;

    /** @var array<string, mixed> */
    public readonly array $rows;

    /**
     * @param array<string, mixed> $rows
     */
    public function __construct(string $key, string $label, array $rows)
    {
        $this->key = $key;
        $this->label = $label;
        $this->rows = $rows;
    }
}
