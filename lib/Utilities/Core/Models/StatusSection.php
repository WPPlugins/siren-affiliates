<?php

namespace Siren\Utilities\Core\Models;

/**
 * One labelled section of a {@see StatusReport}. Rows are freeform so each
 * contributor can surface its own status chips, counts, and diagnostic fields
 * without a shared shape.
 */
final class StatusSection
{
    public readonly string $key;
    public readonly string $label;

    /** @var list<array<string, mixed>> */
    public readonly array $rows;

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(string $key, string $label, array $rows)
    {
        $this->key = $key;
        $this->label = $label;
        $this->rows = $rows;
    }
}
