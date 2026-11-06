<?php

namespace Siren\Organizations\Core\Exceptions;

use Exception;

/**
 * Another organization already holds the slug. Slugs are unique across every
 * organization, so the only thing this reveals is that the slug is taken.
 *
 * @see \Siren\Organizations\Service\Services\OrgSlugChanger
 */
class OrgSlugTakenException extends Exception
{
}
