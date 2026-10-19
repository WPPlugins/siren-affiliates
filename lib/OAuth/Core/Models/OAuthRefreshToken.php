<?php

namespace Siren\OAuth\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class OAuthRefreshToken implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected string $tokenHash;
    protected string $clientId;
    protected string $scopes;
    protected ?string $resourceUri;
    protected DateTime $expiresAt;
    protected int $revoked;
    protected ?int $orgId;
    protected ?string $familyId;
    protected ?DateTime $rotatedAt;
    protected ?int $parentId;
    protected ?DateTime $reissuedAt;
    protected ?string $attemptHash;

    public function __construct(
        int       $id,
        string    $tokenHash,
        string    $clientId,
        string    $scopes = '[]',
        ?string   $resourceUri = null,
        ?DateTime $expiresAt = null,
        int       $revoked = 0,
        ?DateTime $createdDate = null,
        ?int      $orgId = null,
        ?string   $familyId = null,
        ?DateTime $rotatedAt = null,
        ?int      $parentId = null,
        ?DateTime $reissuedAt = null,
        ?string   $attemptHash = null
    ) {
        $this->id = $id;
        $this->tokenHash = $tokenHash;
        $this->clientId = $clientId;
        $this->scopes = $scopes;
        $this->resourceUri = $resourceUri;
        $this->expiresAt = $expiresAt ?? new DateTime('+90 days');
        $this->revoked = $revoked;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->orgId = $orgId;
        $this->familyId = $familyId;
        $this->rotatedAt = $rotatedAt;
        $this->parentId = $parentId;
        $this->reissuedAt = $reissuedAt;
        $this->attemptHash = $attemptHash;
    }

    public function getIdentity(): array
    {
        return ['id' => $this->id];
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    /**
     * The organization the original consent scoped this grant to; every
     * rotation carries it forward.
     */
    public function getOrgId(): ?int
    {
        return $this->orgId;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getScopes(): string
    {
        return $this->scopes;
    }

    /** @return string[] */
    public function getScopesArray(): array
    {
        return json_decode($this->scopes, true) ?: [];
    }

    public function getResourceUri(): ?string
    {
        return $this->resourceUri;
    }

    public function getExpiresAt(): DateTime
    {
        return $this->expiresAt;
    }

    public function getRevoked(): int
    {
        return $this->revoked;
    }

    public function isRevoked(): bool
    {
        return $this->revoked === 1;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt < new DateTime();
    }

    /**
     * The chain of rotations this token belongs to, from one authorization.
     * Null on a token issued before families were tracked, until its first
     * rotation gives it one.
     */
    public function getFamilyId(): ?string
    {
        return $this->familyId;
    }

    /**
     * When this token was exchanged for the next one in its family, or null
     * when it never was. A token revoked any other way has no rotation time.
     */
    public function getRotatedAt(): ?DateTime
    {
        return $this->rotatedAt;
    }

    /**
     * The token this one replaced, or null for the first token of a family
     * and for a token issued before families were tracked.
     */
    public function getParentId(): ?int
    {
        return $this->parentId;
    }

    /**
     * When a repeat of the previous token handed this token out a second
     * time, or null when only one request ever received it.
     */
    public function getReissuedAt(): ?DateTime
    {
        return $this->reissuedAt;
    }

    /**
     * A hash of the attempt id the request that rotated this token sent, or
     * null when it sent none. The site sends the same id on each try of one
     * refresh, so a retry can be told from another party's copy.
     */
    public function getAttemptHash(): ?string
    {
        return $this->attemptHash;
    }

    public function wasReissued(): bool
    {
        return $this->reissuedAt !== null;
    }

    public function wasRotated(): bool
    {
        return $this->rotatedAt !== null;
    }

    /**
     * Whether the rotation happened no more than $seconds ago.
     */
    public function wasRotatedWithin(int $seconds): bool
    {
        return $this->rotatedAt !== null && (time() - $this->rotatedAt->getTimestamp()) <= $seconds;
    }

    public function isLive(): bool
    {
        return !$this->isRevoked() && !$this->isExpired();
    }
}
