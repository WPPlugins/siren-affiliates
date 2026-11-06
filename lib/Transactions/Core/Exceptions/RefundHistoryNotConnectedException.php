<?php

namespace Siren\Transactions\Core\Exceptions;

/**
 * The org has no connection to read refunds through at all, as when no
 * Stripe key is saved. Asking again on a timer would only find the same, so
 * the run waits until a connection is saved.
 */
class RefundHistoryNotConnectedException extends RefundHistoryUnavailableException
{
}
