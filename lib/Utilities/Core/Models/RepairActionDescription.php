<?php

namespace Siren\Utilities\Core\Models;

/**
 * Immutable projection of a {@see \Siren\Utilities\Core\Interfaces\RepairAction}
 * as returned from {@see \Siren\Utilities\Service\Services\RepairActionService::describe()}.
 *
 * Carries the metadata the UI needs to render the repair modal (label,
 * description, argument schema) without exposing the action instance itself.
 */
final class RepairActionDescription
{
    public readonly string $id;
    public readonly string $label;
    public readonly string $description;

    /** @var array<string, array<string, mixed>> */
    public readonly array $args;

    /**
     * @param array<string, array<string, mixed>> $args
     */
    public function __construct(string $id, string $label, string $description, array $args)
    {
        $this->id = $id;
        $this->label = $label;
        $this->description = $description;
        $this->args = $args;
    }
}
