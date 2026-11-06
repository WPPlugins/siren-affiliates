<?php

namespace Siren\Transactions\Core\Exceptions;

use RuntimeException;

/**
 * Another refund holds the transaction, and waiting for it ran out. The
 * refund is sent again later. It is a RuntimeException, as the lock threw
 * before it had a type of its own, so every caller that caught that still
 * catches this.
 *
 * @see \Siren\Transactions\Core\Interfaces\TransactionRefundLock
 */
class TransactionRefundBusyException extends RuntimeException
{
}
