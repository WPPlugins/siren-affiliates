<?php

namespace Siren\Transactions\Core\Exceptions;

use Exception;

/**
 * The platform did not answer a read of an order's refunds, as when it
 * limited the rate or could not be reached. The page being read keeps its
 * place and is read again later.
 */
class RefundHistoryNotAnsweredException extends Exception
{
}
