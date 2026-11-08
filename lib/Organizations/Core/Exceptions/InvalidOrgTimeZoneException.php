<?php

namespace Siren\Organizations\Core\Exceptions;

use Exception;

/**
 * The time zone given for an organization isn't an IANA name. The message says
 * so, in words an admin can act on.
 *
 * @see \Siren\Organizations\Service\Services\OrgTimeZoneChanger
 */
class InvalidOrgTimeZoneException extends Exception
{
}
