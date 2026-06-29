<?php

namespace Siren\Components\Core\Models;

use Siren\Components\Core\Interfaces\Component;

/**
 * Describes a table column that displays a status badge with optional link.
 *
 * This component is used when a column needs to display a styled status indicator
 * (e.g., "Pending", "Active", "Complete") with appropriate CSS styling and optional
 * filtering link.
 *
 * Unlike the standard Column component, this handles rendering status badges with
 * centralized sanitization in the adapter layer.
 *
 * Example use case: Conversions table showing status column with badges.
 */
final class StatusColumn extends Component
{
    /**
     * @param string $id Unique identifier for this column
     * @param string $name Display name for this column
     * @param string $group The group this column belongs to (e.g., 'conversions_table')
     * @param callable $statusCallback Returns status configuration array with keys: 'value' (display text), 'cssClass' (status-specific class), 'linkUrl' (optional filter URL). Receives the row item as parameter.
     * @param string $type The type of component (always 'status_column')
     * @param string|null $after The ID of the column this should appear after, or null to appear at the end
     * @param bool $sortable Whether this column is sortable
     */
    public function __construct(
        string $id,
        public readonly string $name,
        string $group,
        public readonly mixed $statusCallback,
        string $type = 'status_column',
        public readonly string|null $after = null,
        public readonly bool $sortable = false
    ) {
        $this->id = $id;
        $this->group = $group;
        $this->type = $type;
    }
}
