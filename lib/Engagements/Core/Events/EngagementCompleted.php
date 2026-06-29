<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class EngagementCompleted implements Event
{
    protected string $conversionType;
    protected int $opportunityId;

    public function __construct(int $opportunityId, string $conversionType)
    {
        $this->opportunityId = $opportunityId;
        $this->conversionType = $conversionType;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getConversionType(): string
    {
        return $this->conversionType;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'engagement_completed';
    }
}