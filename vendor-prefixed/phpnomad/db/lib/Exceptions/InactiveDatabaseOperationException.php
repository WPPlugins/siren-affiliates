<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Exceptions;

/** An operation-local query strategy was used outside its callback lifetime. */
class InactiveDatabaseOperationException extends \LogicException
{
}
