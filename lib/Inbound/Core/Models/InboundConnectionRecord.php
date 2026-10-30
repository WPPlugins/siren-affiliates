<?php

namespace Siren\Inbound\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One stored connection of a Property to an inbound source, in one mode.
 *
 * A Property has at most one connection per source and mode. The live row
 * also carries the Property's public storefront key for the source and the
 * server-only secret that signs its visit tokens. The signing secret and the
 * storefront secret are held sealed, exactly as the settings table holds
 * them: {@see \Siren\Inbound\Service\Services\InboundConnectionService} seals
 * them on the way in and opens them on the way out, so this model never sees a
 * plain secret.
 *
 * @see InboundConnection The value object the rest of the code works with.
 */
final class InboundConnectionRecord implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    public function __construct(
        int                  $id,
        protected int        $orgId,
        protected int        $propertyId,
        protected string     $sourceSlug,
        protected string     $mode,
        protected string     $token,
        protected ?string    $sealedSigningSecret = null,
        protected ?string    $storefrontKey = null,
        protected ?string    $sealedStorefrontSecret = null,
        protected ?int       $storefrontIssuedAt = null,
        ?DateTime            $createdDate = null,
        ?DateTime            $modifiedDate = null
    ) {
        $this->id = $id;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    public function getSourceSlug(): string
    {
        return $this->sourceSlug;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getSealedSigningSecret(): ?string
    {
        return $this->sealedSigningSecret;
    }

    public function getStorefrontKey(): ?string
    {
        return $this->storefrontKey;
    }

    public function getSealedStorefrontSecret(): ?string
    {
        return $this->sealedStorefrontSecret;
    }

    public function getStorefrontIssuedAt(): ?int
    {
        return $this->storefrontIssuedAt;
    }
}
