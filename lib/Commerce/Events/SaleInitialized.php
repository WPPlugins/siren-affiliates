<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\HasOpportunityId;

class SaleInitialized implements Event, HasOpportunityId
{
    protected int $opportunityId;

    /**
     * @var array{description: string, name: string, value: int, type: string}[]
     */
    protected array $transactionDetails;
    protected string $source;

    /**
     * @var int|string|null
     */
    protected $bindingId;
    protected ?string $type;

    /**
     * @param int $opportunityId
     * @param array $transactionDetails
     * @param string|null $source
     * @param string|null $type
     * @param string|int|null $bindingId
     */
    public function __construct(int $opportunityId, array $transactionDetails, ?string $source, ?string $type, $bindingId = null)
    {
        $this->bindingId = $bindingId;
        $this->opportunityId = $opportunityId;
        $this->transactionDetails = $transactionDetails;
        $this->source = $source;
        $this->type = $type;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    /**
     * @return int|string|null
     */
    public function getBindingId()
    {
        return $this->bindingId;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    /**
     * @return array{description: string, name: string, value: int, type: string, externalId: ?int}[]
     */
    public function getTransactionDetails(): array
    {
        return $this->transactionDetails;
    }


    public static function getId(): string
    {
        return "sale_initialized";
    }
}
