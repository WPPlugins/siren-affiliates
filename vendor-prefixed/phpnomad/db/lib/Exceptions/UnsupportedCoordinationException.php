<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/** The requested coordinated operation cannot start on these resources. */
class UnsupportedCoordinationException extends DatastoreErrorException
{
}
