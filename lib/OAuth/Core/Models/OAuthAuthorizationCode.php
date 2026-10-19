<?php

namespace Siren\OAuth\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class OAuthAuthorizationCode implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected string $codeHash;
    protected string $clientId;
    protected string $redirectUri;
    protected string $scopes;
    protected string $codeChallenge;
    protected string $codeChallengeMethod;
    protected ?string $resourceUri;
    protected DateTime $expiresAt;
    protected int $used;
    protected ?int $orgId;

    public function __construct(
        int       $id,
        string    $codeHash,
        string    $clientId,
        string    $redirectUri,
        string    $scopes = '[]',
        string    $codeChallenge = '',
        string    $codeChallengeMethod = 'S256',
        ?string   $resourceUri = null,
        ?DateTime $expiresAt = null,
        int       $used = 0,
        ?DateTime $createdDate = null,
        ?int      $orgId = null
    ) {
        $this->id = $id;
        $this->codeHash = $codeHash;
        $this->clientId = $clientId;
        $this->redirectUri = $redirectUri;
        $this->scopes = $scopes;
        $this->codeChallenge = $codeChallenge;
        $this->codeChallengeMethod = $codeChallengeMethod;
        $this->resourceUri = $resourceUri;
        $this->expiresAt = $expiresAt ?? new DateTime('+60 seconds');
        $this->used = $used;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->orgId = $orgId;
    }

    public function getIdentity(): array
    {
        return ['id' => $this->id];
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getRedirectUri(): string
    {
        return $this->redirectUri;
    }

    public function getScopes(): string
    {
        return $this->scopes;
    }

    /**
     * The organization the admin authorized at consent — the tenant every
     * token minted from this code is scoped to.
     */
    public function getOrgId(): ?int
    {
        return $this->orgId;
    }

    /** @return string[] */
    public function getScopesArray(): array
    {
        return json_decode($this->scopes, true) ?: [];
    }

    public function getCodeChallenge(): string
    {
        return $this->codeChallenge;
    }

    public function getCodeChallengeMethod(): string
    {
        return $this->codeChallengeMethod;
    }

    public function getResourceUri(): ?string
    {
        return $this->resourceUri;
    }

    public function getExpiresAt(): DateTime
    {
        return $this->expiresAt;
    }

    public function getUsed(): int
    {
        return $this->used;
    }

    public function isUsed(): bool
    {
        return $this->used === 1;
    }

    public function isExpired(): bool
    {
        return $this->expiresAt < new DateTime();
    }
}
