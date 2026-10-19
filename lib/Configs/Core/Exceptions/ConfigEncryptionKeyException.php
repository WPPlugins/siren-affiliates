<?php

namespace Siren\Configs\Core\Exceptions;

use RuntimeException;

/**
 * Thrown when the settings encryption keys are missing or malformed.
 *
 * The message names the setting to fix and never carries key material.
 *
 * @see \Siren\Configs\Core\Models\ConfigEncryptionKeyring::fromString()
 */
class ConfigEncryptionKeyException extends RuntimeException
{
}
