<?php

namespace Siren\Organizations\Core\Exceptions;

/**
 * An organization's email was not sent because the organization's owner has
 * not confirmed their email address. It is not retried. Until the address is
 * confirmed, nothing the organization does reaches people.
 *
 * @see \Siren\Organizations\Core\Interfaces\OrganizationOutreachGate
 */
final class OrganizationMailHeldException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('This email was not sent because the organization\'s owner has not confirmed their email address yet.');
    }
}
