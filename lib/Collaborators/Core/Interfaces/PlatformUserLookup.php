<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * Finds the host platform's user account for an email address.
 *
 * Some platforms keep their own user table apart from Siren's collaborators
 * (WordPress users). Siren maps a collaborator to that account so the
 * collaborator can sign in to their dashboard. This is the seam that asks the
 * platform "who is this email?" without Core calling the platform directly.
 *
 * @see \Siren\WordPress\Core\Services\WordPressPlatformUserLookup
 * @see \Siren\Collaborators\Service\Services\NoPlatformUserLookup
 */
interface PlatformUserLookup
{
    /**
     * @param string $email The email address to look up.
     * @return int|null The platform's user id, or null when no account uses that email.
     */
    public function findUserIdByEmail(string $email): ?int;
}
