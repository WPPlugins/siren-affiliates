<?php

namespace Siren\Http\Core\Exceptions;

/**
 * The host in a customer's URL did not resolve to any address.
 *
 * Nothing was sent. Unlike the other refusals this one can pass on its own,
 * because a DNS lookup can fail for a moment, so a caller may try again later.
 */
class UnresolvableHostException extends UnsafeUrlException
{
}
