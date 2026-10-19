<?php

namespace Siren\Configs\Core\Exceptions;

/**
 * Thrown when a secret setting holds plain text after every stored secret
 * has been encrypted.
 *
 * Cloud writes no plain text once encryption is on, so plain text in a
 * secret setting means someone changed the row outside the application,
 * for example to swap in a webhook signing secret they know. The read fails
 * instead of trusting it.
 *
 * @see \Siren\Configs\Core\Interfaces\ConfigEncryptionStage::refusesPlainText()
 */
class ConfigPlainTextRefusedException extends ConfigValueUnreadableException
{
}
