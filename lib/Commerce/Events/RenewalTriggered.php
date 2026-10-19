<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Transactions\Core\Models\Transaction;

class RenewalTriggered implements Event
{
    /**
     * @var array{description: string, name: string, value: int, type: string}[]
     */
    protected array $transactionDetails;
    protected ?string $bindingDataType;
    protected int|string|null $bindingId;
    protected Transaction $transaction;

    /**
     * @param Transaction $originalTransaction
     * @param int|string|null $bindingId The renewal order's id. WordPress order ids are whole
     *        numbers. A Stripe invoice id, such as `in_1Pq...`, is text.
     * @param string|null $bindingDataType
     */
    public function __construct(
        Transaction   $originalTransaction,
        array $transactionDetails,
        int|string|null $bindingId = null,
        ?string $bindingDataType = null
    )
    {
        $this->transactionDetails = $transactionDetails;
        $this->transaction = $originalTransaction;
        $this->bindingId = $bindingId;
        $this->bindingDataType = $bindingDataType;
    }

    public function getBindingId(): int|string|null
    {
        return $this->bindingId;
    }

    public function getBindingDataType(): ?string
    {
        return $this->bindingDataType;
    }

    /**
     * @return Transaction
     */
    public function getOriginalTransaction(): Transaction
    {
        return $this->transaction;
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
        return 'renewal_triggered';
    }
}