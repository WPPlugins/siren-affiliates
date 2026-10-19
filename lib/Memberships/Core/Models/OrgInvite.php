<?php

namespace Siren\Memberships\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * A pending invitation for a person who has no account yet to join an org.
 *
 * Add-by-email attaches someone who already has an account; an invite is its
 * mirror for someone who doesn't — it holds the org, the role they'll get, and
 * a hashed one-time token, and only becomes a real Membership when they accept
 * and sign up. Modeled on {@see \Siren\PasswordResets\Core\Models\PasswordResetToken}:
 * only the SHA-256 hash of the token is stored, so a leaked row can't be redeemed.
 */
final class OrgInvite implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected int $orgId;
    protected string $email;
    protected string $role;
    protected string $tokenHash;
    protected int $expiresAt;
    protected ?int $usedAt;

    public function __construct(
        int       $id,
        int       $orgId,
        string    $email,
        string    $role,
        string    $tokenHash,
        int       $expiresAt,
        ?int      $usedAt = null,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->orgId = $orgId;
        $this->email = $email;
        $this->role = $role;
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->usedAt = $usedAt;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    public function getUsedAt(): ?int
    {
        return $this->usedAt;
    }

    public function isExpired(?int $now = null): bool
    {
        return ($now ?? time()) >= $this->expiresAt;
    }

    public function isUsed(): bool
    {
        return $this->usedAt !== null;
    }
}
