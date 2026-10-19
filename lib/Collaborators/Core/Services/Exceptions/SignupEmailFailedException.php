<?php

namespace Siren\Collaborators\Core\Services\Exceptions;

use Exception;

/**
 * The signup email bulk action could not send one or more invitations.
 *
 * The message holds the technical cause, such as a mail transport that is not
 * configured. It is for the server log and is never shown to the person who
 * pressed the button: the REST controller answers 502 with a plain message
 * and a stable error code built from the counts carried here.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorBulkActionService
 * @see \Siren\Collaborators\Rest\Service\CollaboratorBulkAction
 */
class SignupEmailFailedException extends Exception
{
    /**
     * @param string $message The technical cause, for the log.
     * @param int $sent How many invites did go out.
     * @param int $failed How many invites could not be sent.
     */
    public function __construct(string $message, protected int $sent = 0, protected int $failed = 0)
    {
        parent::__construct($message);
    }

    public function getSentCount(): int
    {
        return $this->sent;
    }

    public function getFailedCount(): int
    {
        return $this->failed;
    }
}
