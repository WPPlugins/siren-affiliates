<?php

namespace Siren\Configs\Core\Exceptions;

use RuntimeException;

/**
 * Thrown when a stored secret setting cannot be decrypted.
 *
 * Either the stored value was changed outside the application, or it was
 * sealed with a key that is no longer configured. The read fails instead of
 * handing the caller a value it cannot trust. The message names the setting
 * and the key id, never the value.
 *
 * @see \Siren\Configs\Core\Interfaces\ConfigValueProtector::reveal()
 */
class ConfigValueUnreadableException extends RuntimeException
{
}
