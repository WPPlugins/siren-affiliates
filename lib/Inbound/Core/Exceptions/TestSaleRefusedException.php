<?php

namespace Siren\Inbound\Core\Exceptions;

use RuntimeException;

/**
 * A test sale could not be sent, and nothing was recorded. The message says
 * why in words an admin can act on.
 *
 * @see \Siren\Inbound\Service\Services\TestSaleService
 */
final class TestSaleRefusedException extends RuntimeException
{
}
