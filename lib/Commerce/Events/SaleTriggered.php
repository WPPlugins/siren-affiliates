<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\HasOpportunityId;

class SaleTriggered implements Event, HasOpportunityId
{
    protected int $opportunityId;

    /**
     * @var array{description: string, name: string, value: int, type: string}[]
     */
    protected array $transactionDetails;
    protected ?string $bindingDataType;
    protected ?string $bindingId;
    protected string $source;

    /**
     * @param int $opportunityId
     * @param array $transactionDetails
     */
    public function __construct(int $opportunityId, array $transactionDetails, string $source, ?string $bindingId = null, ?string $bindingDataType = null)
    {
        $this->bindingId = $bindingId;
        $this->bindingDataType = $bindingDataType;
        $this->opportunityId = $opportunityId;
        $this->transactionDetails = $transactionDetails;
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

    /**
     * @return array{description: string, name: string, value: int, type: string}[]
     */
    public function getTransactionDetails(): array
    {
        return $this->transactionDetails;
    }

    public static function getId(): string
    {
        return 'sale_triggered';
    }
}
