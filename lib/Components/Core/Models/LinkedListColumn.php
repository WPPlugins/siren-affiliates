<?php

namespace Siren\Components\Core\Models;

use Siren\Components\Core\Interfaces\Component;

/**
 * Describes a table column that displays a list of linked items.
 *
 * This component is used when a column needs to display multiple items as links
 * (e.g., a list of programs, distributors, or other entities associated with a row).
 *
 * Unlike the standard Column component, this handles rendering lists of items with
 * centralized sanitization in the adapter layer.
 *
 * Example use case: Collaborators table showing programs or distributors column.
 */
final class LinkedListColumn extends Component
{
    /**
     * @param string $id Unique identifier for this column
     * @param string $name Display name for this column
     * @param string $group The group this column belongs to (e.g., 'collaborators_table')
     * @param callable $itemsCallback Returns array of items to display. Receives the row item as parameter.
     * @param callable $labelCallback Extracts display label from a single item. Receives one item as parameter.
     * @param callable $urlCallback Generates URL for a single item. Receives one item as parameter.
     * @param string $cssClass CSS class for the list container (default: 'trait--inline')
     * @param string $emptyText Text to display when items array is empty (default: '—')
     * @param string $type The type of component (always 'linked_list_column')
     * @param string|null $after The ID of the column this should appear after, or null to appear at the end
     * @param bool $sortable Whether this column is sortable
     */
    public function __construct(
        string $id,
        public readonly string $name,
        string $group,
        public readonly mixed $itemsCallback,
        public readonly mixed $labelCallback,
        public readonly mixed $urlCallback,
        public readonly string $cssClass = 'trait--inline',
        public readonly string $emptyText = '—',
        string $type = 'linked_list_column',
        public readonly string|null $after = null,
        public readonly bool $sortable = false
    ) {
        $this->id = $id;
        $this->group = $group;
        $this->type = $type;
    }
}
