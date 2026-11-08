<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/** The integration cannot establish whether all changes committed or rolled back. */
class CoordinatedOperationOutcomeUnknownException extends DatastoreErrorException
{
}
