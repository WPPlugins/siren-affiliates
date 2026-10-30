<?php

namespace Siren\Collaborators\Core\Exceptions;

use InvalidArgumentException;

/**
 * A collaborator can't be permanently deleted or erased yet, and the message
 * says what to do first. It is a bad request, so a route answers it as one.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorDeletionGuard
 */
class CollaboratorDeletionRefusedException extends InvalidArgumentException
{
}
