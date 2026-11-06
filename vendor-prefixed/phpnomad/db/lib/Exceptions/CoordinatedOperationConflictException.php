<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Exceptions;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/** A concurrency conflict prevented the operation and rollback was confirmed. */
class CoordinatedOperationConflictException extends DatastoreErrorException
{
}
