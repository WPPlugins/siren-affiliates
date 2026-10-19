<?php

namespace Siren\Collaborators\Service\Services;

use Siren\Collaborators\Core\Interfaces\PlatformUserLookup;

/**
 * The default lookup for a platform with no user table of its own to search.
 *
 * It finds nobody. WordPress overrides it. On the SaaS a collaborator is tied
 * to a user when they claim their account, so there is nothing to look up by
 * email here.
 */
class NoPlatformUserLookup implements PlatformUserLookup
{
    /** @inheritDoc */
    public function findUserIdByEmail(string $email): ?int
    {
        return null;
    }
}
