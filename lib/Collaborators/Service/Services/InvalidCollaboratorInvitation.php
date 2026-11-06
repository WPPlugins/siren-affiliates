<?php

namespace Siren\Collaborators\Service\Services;

/**
 * An invitation link that can't be used: malformed, expired, or signed for
 * something else. The message is safe to show the person who opened it.
 */
class InvalidCollaboratorInvitation extends \RuntimeException
{
}
