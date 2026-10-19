<?php

namespace Siren\OAuth\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class OAuthDeviceCode implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected string $deviceCodeHash;
    protected string $userCode;
    protected string $clientId;
    protected string $scopes;
    protected DateTime $expiresAt;
    protected int $interval;
    protected string $status; // pending|authorized|denied|expired

    public function __construct(
        int       $id,
        string    $deviceCodeHash,
        string    $userCode,
        string    $clientId,
        string    $scopes = '[]',
        ?DateTime $expiresAt = null,
        int       $interval = 5,
        string    $status = 'pending',
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->deviceCodeHash = $deviceCodeHash;
        $this->userCode = $userCode;
        $this->clientId = $clientId;
        $this->scopes = $scopes;
        $this->expiresAt = $expiresAt ?? new DateTime('+10 minutes');
        $this->interval = $interval;
        $this->status = $status;
        $this->createdDate = $createdDate ?? new DateTime();
    }

    public function getIdentity(): array { return ['id' => $this->id]; }
    public function getId(): int { return $this->id; }
    public function getDeviceCodeHash(): string { return $this->deviceCodeHash; }
    public function getUserCode(): string { return $this->userCode; }
    public function getClientId(): string { return $this->clientId; }
    public function getScopes(): string { return $this->scopes; }
    /** @return string[] */
    public function getScopesArray(): array { return json_decode($this->scopes, true) ?: []; }
    public function getExpiresAt(): DateTime { return $this->expiresAt; }
    public function getInterval(): int { return $this->interval; }
    public function getStatus(): string { return $this->status; }
    public function isPending(): bool { return $this->status === 'pending'; }
    public function isAuthorized(): bool { return $this->status === 'authorized'; }
    public function isDenied(): bool { return $this->status === 'denied'; }
    public function isExpired(): bool { return $this->expiresAt < new DateTime() || $this->status === 'expired'; }
}
