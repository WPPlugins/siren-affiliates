<?php

namespace Siren\Users\Service\Exceptions;

use Exception;

/**
 * A link or unlink Siren will not make, with a message written for the person
 * who asked: their account already holds another collaborator in that org,
 * the collaborator belongs to another account, or unlinking would leave the
 * account with no organization to sign in to. Maps to a 409.
 */
class CollaboratorLinkRefusedException extends Exception
{
}
