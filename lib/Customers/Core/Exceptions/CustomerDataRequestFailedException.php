<?php

namespace Siren\Customers\Core\Exceptions;

use RuntimeException;

/**
 * An export or erasure request that could not be carried out, such as when
 * Siren Cloud can't be reached from a connected site. The message is safe to
 * show the merchant and never names the shopper.
 */
class CustomerDataRequestFailedException extends RuntimeException
{
}
