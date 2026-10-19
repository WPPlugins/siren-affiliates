<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\HasOpportunityId;

class LeadTriggered implements Event, HasOpportunityId
{
    protected int $opportunityId;
    protected ?string $bindingDataType;
    protected ?string $bindingId;
    protected string $source;

    /**
     * @param int $opportunityId
     * @param string $source
     * @param string|null $bindingId
     * @param string|null $bindingDataType
     */
    public function __construct(
        int $opportunityId,
        string $source,
        ?string $bindingId = null,
        ?string $bindingDataType = null
    ) {
        $this->bindingId = $bindingId;
        $this->bindingDataType = $bindingDataType;
        $this->opportunityId = $opportunityId;
        $this->source = $source;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getBindingId(): ?string
    {
        return $this->bindingId;
    }

    public function getBindingDataType(): ?string
    {
        return $this->bindingDataType;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public static function getId(): string
    {
        return 'lead_triggered';
    }
}
