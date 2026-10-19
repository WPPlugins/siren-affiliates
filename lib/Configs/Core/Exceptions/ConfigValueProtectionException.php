<?php

namespace Siren\Configs\Core\Exceptions;

use RuntimeException;

/**
 * Thrown when a secret setting cannot be encrypted for storage, such as a
 * value too long for its column once encrypted. The write fails instead of
 * storing a truncated or unencrypted value. The message never carries the
 * value.
 *
 * @see \Siren\Configs\Core\Interfaces\ConfigValueProtector::protect()
 */
class ConfigValueProtectionException extends RuntimeException
{
}
