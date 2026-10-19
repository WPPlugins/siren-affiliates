<?php

namespace Siren\OAuth\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One OAuth client cut off from one organization.
 *
 * A client is not tied to one org, so revoking the client itself would also
 * cut it off from every other org that approved it. When a site disconnects
 * from an org, or an org admin disconnects it, Cloud records the pair here.
 * The pair stays refused until an admin of that org approves the client
 * again, which stamps {@see getReauthorizedAt()}. Access tokens issued
 * before {@see getRevokedAt()} stay refused even then.
 */
final class OAuthClientRevocation implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    public function __construct(
        int $id,
        protected string $clientId,
        protected int $orgId,
        protected DateTime $revokedAt,
        protected ?DateTime $reauthorizedAt = null,
        ?DateTime $createdDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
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

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getRevokedAt(): DateTime
    {
        return $this->revokedAt;
    }

    /** When an admin of the org approved the client again, or null while it stays cut off. */
    public function getReauthorizedAt(): ?DateTime
    {
        return $this->reauthorizedAt;
    }

    /** Whether the pair is still refused. */
    public function isInForce(): bool
    {
        return $this->reauthorizedAt === null;
    }
}
