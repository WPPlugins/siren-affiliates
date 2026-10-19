<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Opportunities\Core\Interfaces\HasOpportunityId;
use Siren\Transactions\Core\Models\Transaction;

class ConversionInitialized implements Event, HasOpportunityId
{

    protected int $opportunityId;
    protected string $conversionType;
    protected array $transactionDetails;
    protected ?string $bindingDataType;
    protected $bindingId;
    protected $transaction;

    /**
     * @param int $opportunityId
     * @param array{description: string, name: string, value: int}[] | Transaction $transactionDetails
     * @param string $type
     * @param null $bindingId
     * @param string|null $bindingDataType
     */
    public function __construct(int $opportunityId, $transaction, string $type, $bindingId = null, ?string $bindingDataType = null)
    {
        $this->opportunityId = $opportunityId;

        if($transaction instanceof Transaction) {
            $this->transaction = $transaction;
        } else {
            $this->transactionDetails = $transaction;
        }

        $this->conversionType = $type;
        $this->bindingDataType = $bindingDataType;
        $this->bindingId = $bindingId;
    }

    /**
     * @return int|null|string
     */
    public function getBindingId()
    {
        return $this->bindingId;
    }

    public function getBindingDataType(): ?string
    {
        return $this->bindingDataType;
    }

    /**
     * Returns the opportunity ID associated with this conversion.
     *
     * @return int The opportunity identifier.
     */
    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getConversionType(): string
    {
        return $this->conversionType;
    }

    /**
     * @return array{description: string, name: string, value: int}[]
     */
    public function getTransactionDetails(): array
    {
        return $this->transactionDetails;
    }

    public function getTransaction(): ?Transaction
    {
        return $this->transaction;
    }

    /**
     * Returns the unique event identifier for this conversion initialized event.
     *
     * @return string The event identifier.
     */
    public static function getId(): string
    {
        return 'conversion_initialized';
    }
}
