<?php

namespace Siren\Users\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A revoked session token, kept until it would have expired on its own.
 *
 * Session tokens are otherwise stateless, so revocation (logout) needs a list
 * of jtis to refuse. This is the durable record of that list; an entry only
 * has to outlive the token, after which it is moot and gets pruned.
 *
 * @see \Siren\Users\Core\Interfaces\SessionRevocationList
 */
final class RevokedSession implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected string $jti;
    protected int $expiresAt;

    public function __construct(
        int       $id,
        string    $jti,
        int       $expiresAt,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->jti = $jti;
        $this->expiresAt = $expiresAt;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    /**
     * The token's unique id (the `jti` JWT claim).
     */
    public function getJti(): string
    {
        return $this->jti;
    }

    /**
     * Unix time the token expires on its own. After this the entry is moot.
     */
    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }
}
