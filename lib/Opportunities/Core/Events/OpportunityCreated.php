<?php

namespace Siren\Opportunities\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * An opportunity was created.
 *
 * Broadcast by {@see \Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService}
 * when it writes a new opportunity, and never when it updates one that
 * exists. A trigger that lands on an existing opportunity raises only
 * {@see OpportunityTriggered}.
 */
final class OpportunityCreated implements Event
{
    public function __construct(protected readonly Opportunity $opportunity)
    {
    }

    public function getOpportunity(): Opportunity
    {
        return $this->opportunity;
    }

    public static function getId(): string
    {
        return 'opportunity_created';
    }
}
