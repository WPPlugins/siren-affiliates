<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class EngagementInitialized implements Event
{

    protected int $opportunityId;
    protected string $engagementType;


    protected array $transactionDetails;

    /**
     * @param int $opportunityId
     * @param array{description: string, name: string, value: int}[] $transactionDetails
     * @param string $type
     */
    public function __construct(int $opportunityId, array $transactionDetails, string $type)
    {
        $this->opportunityId = $opportunityId;
        $this->transactionDetails = $transactionDetails;
        $this->engagementType = $type;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getEngagementType(): string
    {
        return $this->engagementType;
    }

    /**
     * @return array{description: string, name: string, value: int}[]
     */
    public function getTransactionDetails(): array
    {
        return $this->transactionDetails;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'Engagement_initialized';
    }
}