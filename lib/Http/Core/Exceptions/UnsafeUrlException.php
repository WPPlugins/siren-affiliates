<?php

namespace Siren\Http\Core\Exceptions;

/**
 * A URL a customer supplied is not one the platform will connect to.
 *
 * The message is written for the customer who typed the URL, so it names the
 * rule that was broken and never an internal address or host.
 */
class UnsafeUrlException extends \RuntimeException
{
}
