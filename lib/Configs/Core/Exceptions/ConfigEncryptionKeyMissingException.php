<?php

namespace Siren\Configs\Core\Exceptions;

/**
 * Thrown when a stored secret was sealed with a key that is not configured,
 * or when no keys are configured at all.
 *
 * Unlike a tampered value, this usually means a key was retired while rows
 * still used it. The installer stops on it so a deploy cannot go live with
 * credentials it cannot read.
 *
 * @see \Siren\Configs\Service\Services\EncryptingConfigValueProtector::reveal()
 */
class ConfigEncryptionKeyMissingException extends ConfigValueUnreadableException
{
}
