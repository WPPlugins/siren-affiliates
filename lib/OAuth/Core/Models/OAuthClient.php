<?php

namespace Siren\OAuth\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class OAuthClient implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected string $clientId;
    protected ?string $clientSecretHash;
    protected string $clientName;
    protected string $redirectUris;
    protected string $grantTypes;
    protected string $tokenEndpointAuthMethod;
    protected string $scopes;
    protected string $status;
    protected bool $trusted;
    protected ?DateTime $dateUpdated;
    /**
     * Null by default, so a copy the cache kept from before this property
     * existed is restored as a client with no software id.
     */
    protected ?string $softwareId = null;

    /**
     * @param string|null $softwareId The RFC 7591 `software_id` the client registered with, such as `siren-medusa` ({@see \Siren\OAuth\Core\Enums\ConnectorSoftware}). Null when it sent none.
     */
    public function __construct(
        int       $id,
        string    $clientId,
        ?string   $clientSecretHash,
        string    $clientName,
        string    $redirectUris = '[]',
        string    $grantTypes = '["authorization_code"]',
        string    $tokenEndpointAuthMethod = 'none',
        string    $scopes = '[]',
        string    $status = 'active',
        bool      $trusted = false,
        ?DateTime $dateUpdated = null,
        ?DateTime $createdDate = null,
        ?string   $softwareId = null
    ) {
        $this->id = $id;
        $this->clientId = $clientId;
        $this->clientSecretHash = $clientSecretHash;
        $this->clientName = $clientName;
        $this->redirectUris = $redirectUris;
        $this->grantTypes = $grantTypes;
        $this->tokenEndpointAuthMethod = $tokenEndpointAuthMethod;
        $this->scopes = $scopes;
        $this->status = $status;
        $this->trusted = $trusted;
        $this->dateUpdated = $dateUpdated;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->softwareId = $softwareId;
    }

    public function getIdentity(): array
    {
        return ['id' => $this->id];
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function getClientSecretHash(): ?string
    {
        return $this->clientSecretHash;
    }

    public function getClientName(): string
    {
        return $this->clientName;
    }

    public function getRedirectUris(): string
    {
        return $this->redirectUris;
    }

    /** @return string[] */
    public function getRedirectUrisArray(): array
    {
        return json_decode($this->redirectUris, true) ?: [];
    }

    public function getGrantTypes(): string
    {
        return $this->grantTypes;
    }

    /** @return string[] */
    public function getGrantTypesArray(): array
    {
        return json_decode($this->grantTypes, true) ?: [];
    }

    public function getTokenEndpointAuthMethod(): string
    {
        return $this->tokenEndpointAuthMethod;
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

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isTrusted(): bool
    {
        return $this->trusted;
    }

    public function getDateUpdated(): ?DateTime
    {
        return $this->dateUpdated;
    }

    /**
     * The `software_id` the client registered with, or null when it sent none.
     */
    public function getSoftwareId(): ?string
    {
        return $this->softwareId;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
