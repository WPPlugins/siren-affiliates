<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Models\Allocation;
use Siren\Distributions\Core\Models\Distribution;

class AllocationCompleted implements Event
{
    protected Allocation $allocation;

    public function __construct(Allocation $allocation)
    {
        $this->allocation = $allocation;
    }

    public function getAllocation(): Allocation
    {
        return $this->allocation;
    }

    /**
     * Retrieves the unique event identifier for allocation completion events.
     *
     * @return string The event ID 'allocation_completed'.
     */
    public static function getId(): string
    {
        return 'allocation_completed';
    }
}
