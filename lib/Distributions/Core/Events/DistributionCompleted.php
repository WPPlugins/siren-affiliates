<?php

namespace Siren\Distributions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Distributions\Core\Models\Distribution;

class DistributionCompleted implements Event
{
    protected Distribution $distribution;

    public function __construct(Distribution $distribution)
    {
        $this->distribution = $distribution;
    }

    public function getDistribution(): Distribution
    {
        return $this->distribution;
    }

    /**
     * Retrieves the unique event identifier for distribution completion events.
     *
     * @return string The event ID 'distribution_initialized'.
     */
    public static function getId(): string
    {
        return 'distribution_initialized';
    }
}
