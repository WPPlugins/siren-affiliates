<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\HasOpportunityId;

class LeadInitialized implements Event, HasOpportunityId
{
    protected int $opportunityId;
    protected string $source;
    protected ?string $type;

    /**
     * @var int|string|null
     */
    protected $bindingId;

    /**
     * @param int $opportunityId The opportunity associated with this lead
     * @param string $source The source system (e.g., 'gravity_forms', 'wpforms')
     * @param string|null $type The type of entity (e.g., 'form')
     * @param int|string|null $bindingId The ID of the entity that generated the lead
     */
    public function __construct(
        int $opportunityId,
        string $source,
        ?string $type = null,
        $bindingId = null
    ) {
        $this->opportunityId = $opportunityId;
        $this->source = $source;
        $this->type = $type;
        $this->bindingId = $bindingId;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    /**
     * @return int|string|null
     */
    public function getBindingId()
    {
        return $this->bindingId;
    }

    public static function getId(): string
    {
        return 'lead_initialized';
    }
}
