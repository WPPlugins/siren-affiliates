<?php

namespace Siren\Components\Core\Models;

use Siren\Components\Core\Interfaces\Component;

/**
 * Describes a table column component.
 * 
 * This model describes what the column is, not how to render it.
 * Rendering is handled by adapters in the Service layer.
 * 
 * Callbacks return raw data (no HTML) - the template handles all presentation.
 */
final class Column extends Component
{
    /**
     * @param string $id Unique identifier for this column
     * @param string $name Display name for this column
     * @param string $group The group this column belongs to (e.g., 'programs_table')
     * @param callable|null $valueCallback Returns the display value for the item. Receives the item as parameter. HTML will be stripped.
     * @param callable|null $linkCallback Returns the URL to link to. Receives the item as parameter. If null, no link is rendered.
     * @param string $type The type of component (always 'column')
     * @param string|null $after The ID of the column this should appear after, or null to appear at the end
     * @param bool $sortable Whether this column is sortable
     */
    public function __construct(
        string $id,
        public readonly string $name,
        string $group,
        public readonly mixed $valueCallback = null,
        public readonly mixed $linkCallback = null,
        string $type = 'column',
        public readonly string|null $after = null,
        public readonly bool $sortable = false
    ) {
        $this->id = $id;
        $this->group = $group;
        $this->type = $type;
    }
}
