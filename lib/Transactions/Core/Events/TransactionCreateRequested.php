<?php

namespace Siren\Transactions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

class TransactionCreateRequested implements Event
{
    public static function getId(): string
    {
        return 'transaction_create_requested';
    }

    function __construct(protected array $transactionDetails, protected $bindingId = null, protected ?string $bindingDataType = null)
    {
    }

    /**
     * Add a transaction detail to the request.
     *
     * @param array $detail
     * @return $this
     */
    public function addTransactionDetail(array $detail): static
    {
        $this->transactionDetails[] = $detail;

        return $this;
    }

    /**
     * Replaces the transaction details, such as with the same lines carrying
     * more of what Siren knows about them.
     *
     * @param array<array-key, mixed> $transactionDetails
     * @return $this
     */
    public function setTransactionDetails(array $transactionDetails): static
    {
        $this->transactionDetails = $transactionDetails;

        return $this;
    }

    /**
     * Get the transaction details.
     *
     * @return array
     */
    public function getTransactionDetails(): array
    {
        return $this->transactionDetails;
    }

    /**
     * Get the binding ID.
     *
     * @return int|string|null
     */
    public function getBindingId()
    {
        return $this->bindingId;
    }

    /**
     * Get the binding data type.
     *
     * @return string|null
     */
    public function getBindingDataType(): ?string
    {
        return $this->bindingDataType;
    }
}