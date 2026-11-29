<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;

class ConversionRenewed implements Event
{

    protected array $originalEngagements;
    protected string  $conversionType;
    protected Transaction $transaction;
    protected ?string $bindingDataType;
    protected int|string|null $bindingId;
    protected readonly ?Transaction $originalTransaction;

    /**
     * @param Engagement[] $originalEngagements
     * @param array{description: string, name: string, value: int}[] $transactionDetails
     * @param string $type
     * @param int|string|null $bindingId
     * @param string|null $bindingDataType
     * @param Transaction|null $originalTransaction The sale this renews, which the sale rules judge.
     */
    public function __construct(array $originalEngagements, Transaction $transaction, string $type, int|string|null $bindingId = null, ?string $bindingDataType = null, ?Transaction $originalTransaction = null)
    {
        $this->originalTransaction = $originalTransaction;
        $this->originalEngagements = $originalEngagements;
        $this->transaction = $transaction;
        $this->conversionType = $type;
        $this->bindingDataType = $bindingDataType;
        $this->bindingId = $bindingId;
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
     * @return Engagement[]
     */
    public function getOriginalEngagements(): array
    {
        return $this->originalEngagements;
    }

    public function getConversionType(): string
    {
        return $this->conversionType;
    }

    /**
     * The sale this renews, when the renewal knows it. A renewal is judged
     * by the original sale, since nothing records a customer for its own
     * transaction.
     */
    public function getOriginalTransaction(): ?Transaction
    {
        return $this->originalTransaction;
    }

    /**
     * @return Transaction
     */
    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    /**
     * Returns the unique event identifier for this conversion renewal event.
     *
     * @return string The event identifier.
     */
    public static function getId(): string
    {
        return 'conversion_renewed';
    }
}