<?php

namespace Siren\OAuth\Core\Interfaces;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Marks a refresh token as handed out a second time, in one statement that
 * only one request can win.
 *
 * Cloud answers one repeat of a rotation with the token it rotated to. Two
 * repeats that arrive together both read the token as not yet handed out
 * twice, so reading first and writing after would answer both. The
 * framework's query strategy updates by id only, so the condition needs a
 * platform implementation, the way an atomic increment does.
 *
 * @see \Siren\SaaS\Database\MySqlRefreshTokenReissueClaim
 */
interface RefreshTokenReissueClaim
{
    /**
     * Sets the token's `reissuedAt` when it is still unset.
     *
     * @return bool True when this call set it, false when another request had.
     * @throws DatastoreErrorException
     */
    public function claim(int $tokenId, DateTime $at): bool;
}
