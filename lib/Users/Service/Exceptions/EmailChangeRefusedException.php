<?php

namespace Siren\Users\Service\Exceptions;

/**
 * A founder asked to move their unconfirmed address to one that cannot be
 * used. The message is written for them and is safe to show. Maps to a 422
 * at the REST boundary.
 */
class EmailChangeRefusedException extends \RuntimeException
{
    public const TAKEN_MESSAGE = 'That address already has a Siren account. Sign in to it, or use a different address.';
}
