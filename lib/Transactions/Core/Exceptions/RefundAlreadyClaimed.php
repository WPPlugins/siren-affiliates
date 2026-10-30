<?php

namespace Siren\Transactions\Core\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Another request mapped the same platform refund a moment earlier, so this
 * one recorded nothing.
 *
 * @see \Siren\Transactions\Engine\Core\Services\RefundLineRecorder
 */
final class RefundAlreadyClaimed extends RuntimeException
{
    public function __construct(string $refundId, ?Throwable $previous = null)
    {
        parent::__construct(sprintf('Refund %s is already recorded.', $refundId), 0, $previous);
    }
}
