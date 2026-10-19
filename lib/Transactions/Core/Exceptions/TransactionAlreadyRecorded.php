<?php

namespace Siren\Transactions\Core\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;

/**
 * Thrown when a transaction is asked for with a binding (an external order)
 * that already has one.
 *
 * This is an expected outcome, not a fault. Webhook senders retry, and they
 * retry in parallel, so two deliveries of one order can both pass the "is this
 * order recorded?" look and both reach the insert. Exactly one of them gets the
 * transaction. The other gets this, having recorded nothing.
 *
 * @see \Siren\Transactions\Core\Services\TransactionCreateService::maybeCreateTransaction()
 */
class TransactionAlreadyRecorded extends DuplicateEntryException
{
    public function __construct(
        protected int|string $bindingId,
        protected string $bindingDataType,
        ?\Throwable $previous = null
    ) {
        parent::__construct('A transaction is already recorded for this order.', 409, $previous);
    }

    public function getBindingId(): int|string
    {
        return $this->bindingId;
    }

    public function getBindingDataType(): string
    {
        return $this->bindingDataType;
    }
}
