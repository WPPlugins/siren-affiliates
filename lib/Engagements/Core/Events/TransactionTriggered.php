<?php

namespace Siren\Engagements\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\Amount;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

class TransactionTriggered implements Event
{
    protected int $opportunityId;

    /**
     * @var array{description: string, name: string, value: int}[]
     */
    protected array $transactionDetails;

    public function __construct(int $opportunityId, array $transactionDetails)
    {
        $this->opportunityId = $opportunityId;
        $this->transactionDetails = $transactionDetails;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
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
        return 'transaction_triggered';
    }
}