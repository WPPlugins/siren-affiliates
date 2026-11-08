<?php

namespace Siren\Engagements\Service\Services;

use Siren\Engagements\Core\Interfaces\TriggerTypeColumn;

/**
 * The column for a build with no engagements table of its own, such as the
 * connector. Whatever stores its engagements looks after the column.
 */
class AssumedTriggerTypeColumn implements TriggerTypeColumn
{
    public function isPresent(): bool
    {
        return true;
    }

    public function add(): void
    {
    }
}
