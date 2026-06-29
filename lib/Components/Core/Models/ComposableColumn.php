<?php

namespace Siren\Components\Core\Models;

use Siren\Components\Core\Interfaces\Component;

/**
 * Describes a table column that renders another component.
 *
 * This component enables composition patterns where a column needs to render
 * a nested component (e.g., Status, Badge) rather than just text or links.
 *
 * The adapter detects the component type returned by the callback and delegates
 * to the appropriate renderer while maintaining centralized security.
 *
 * Example use case: Conversions table status column rendering a Status component.
 */
final class ComposableColumn extends Component
{
    /**
     * @param string $id Unique identifier for this column
     * @param string $name Display name for this column
     * @param string $group The group this column belongs to (e.g., 'conversions_table')
     * @param callable $componentCallback Returns a Component instance to render. Receives the row item as parameter.
     * @param string $type The type of component (always 'composable_column')
     * @param string|null $after The ID of the column this should appear after, or null to appear at the end
     * @param bool $sortable Whether this column is sortable
     */
    public function __construct(
        string $id,
        public readonly string $name,
        string $group,
        public readonly mixed $componentCallback,
        string $type = 'composable_column',
        public readonly string|null $after = null,
        public readonly bool $sortable = false
    ) {
        $this->id = $id;
        $this->group = $group;
        $this->type = $type;
    }
}
