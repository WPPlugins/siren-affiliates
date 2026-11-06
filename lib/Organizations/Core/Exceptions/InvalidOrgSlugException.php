<?php

namespace Siren\Organizations\Core\Exceptions;

use Exception;

/**
 * The slug given for an organization can't be used. The message says why, in
 * words an admin can act on.
 *
 * @see \Siren\Organizations\Service\Services\OrgSlugChanger
 */
class InvalidOrgSlugException extends Exception
{
}
