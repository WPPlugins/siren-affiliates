<?php

namespace Siren\Transactions\Core\Exceptions;

use Exception;

/**
 * The platform's connection does not let Siren read refunds now: no key is
 * saved, or the saved key was refused. Nothing is read and nothing is marked
 * done, so a later run tries again once the connection allows it.
 */
class RefundHistoryUnavailableException extends Exception
{
}
