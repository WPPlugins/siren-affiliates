<?php

namespace Siren\Incentives\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class LeadDuplicationCheckRequested implements Event
{
    protected bool $hasDuplicateLead = false;

    public function __construct(public readonly int $programId, public readonly int $opportunityId, public readonly int $currentEngagement)
    {

    }

    public function setHasDuplicateLead(bool $hasDuplicateLead): void
    {
        $this->hasDuplicateLead = $hasDuplicateLead;
    }

    public function getHasDuplicateLead(): bool
    {
        return $this->hasDuplicateLead;
    }

    public static function getId(): string
    {
        return 'lead_duplication_check_requested';
    }
}