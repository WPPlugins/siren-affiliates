<?php

namespace Siren\WordPress\Core\Services;

use Siren\Collaborators\Core\Interfaces\PlatformUserLookup;

/**
 * Looks a WordPress user up by email.
 *
 * @see \Siren\Collaborators\Service\UpgradeRoutines\MapCollaboratorsToUsers
 */
class WordPressPlatformUserLookup implements PlatformUserLookup
{
    /** @inheritDoc */
    public function findUserIdByEmail(string $email): ?int
    {
        $user = get_user_by('email', $email);

        return $user ? (int) $user->ID : null;
    }
}
