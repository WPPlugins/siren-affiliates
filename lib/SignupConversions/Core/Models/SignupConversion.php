<?php

namespace Siren\SignupConversions\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One self-serve signup waiting to become, or already reported as, a
 * completed signup.
 *
 * The row is written when someone founds an org through public signup. It is
 * claimed the first time that founder gets a session, which is the moment the
 * signup is complete: the address is confirmed and they are in. A claimed row
 * is never claimed again, so the conversion is reported at most once.
 *
 * The attribution is what the visitor's browser carried from the website at
 * signup: an analytics client id, a session id, the analytics consent and the
 * campaign. It never holds an email address, a code or a token, and it is
 * emptied once the row is claimed.
 */
final class SignupConversion implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    public function __construct(
        int $id,
        protected int $orgId,
        protected int $userId,
        protected string $attribution,
        protected int $createdAt,
        protected ?int $claimedAt,
        protected ?string $outcome
    ) {
        $this->id = $id;
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    /**
     * The founding admin.
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * The attribution captured at signup, as JSON. `{}` once claimed.
     */
    public function getAttribution(): string
    {
        return $this->attribution;
    }

    /**
     * When the org was founded, as a Unix timestamp.
     */
    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    /**
     * When the founder first got a session, as a Unix timestamp. Null until then.
     */
    public function getClaimedAt(): ?int
    {
        return $this->claimedAt;
    }

    /**
     * What happened to the report once claimed, such as `sent` or
     * `no_consent`. Null until claimed.
     */
    public function getOutcome(): ?string
    {
        return $this->outcome;
    }
}
