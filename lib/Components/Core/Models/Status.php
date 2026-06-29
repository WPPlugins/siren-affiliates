<?php

namespace Siren\Components\Core\Models;

use Siren\Components\Core\Interfaces\Component;

/**
 * Describes a status badge component.
 *
 * This model describes what the status is, not how to render it.
 * Rendering is handled by adapters in the Service layer.
 *
 * Callbacks return raw data - the template handles all presentation.
 */
final class Status extends Component
{
    /**
     * @param string $id Unique identifier for this status
     * @param string $value The display value for this status (e.g., 'Complete', 'Pending')
     * @param string $cssClass The CSS class for styling (e.g., 'active', 'inactive', 'pending')
     * @param string|null $linkUrl Optional URL to link the status badge to
     */
    public function __construct(
        string $id,
        public readonly string $value,
        public readonly string $cssClass,
        public readonly ?string $linkUrl = null
    ) {
        $this->id = $id;
        $this->type = 'status';
        $this->group = 'status';
    }
}
