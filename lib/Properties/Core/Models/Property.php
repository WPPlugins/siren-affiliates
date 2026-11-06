<?php

namespace Siren\Properties\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Properties\Core\Enums\PropertyKind;

/**
 * A registered site (typically a customer's WordPress install) under an Org,
 * or a storefront: a shop people visit in person, with no address
 * ({@see PropertyKind}).
 *
 * Properties are the SaaS-side anchor for per-site context: they carry the
 * site's home URL, platform identifier, and an optional pointer back to the
 * matching Activation row in siren-auth-service. When a connector pushes an
 * event, the auth credential resolves to a Property, which both gates
 * cross-property scoping (program/distributor filtering) and supplies the
 * base URL needed to render deep links back to the originating system
 * (e.g., the WC order edit screen).
 *
 * SaaS-only — never installed on the WordPress plugin.
 */
final class Property implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected int $orgId;
    protected string $name;
    protected string $siteUrl;
    protected string $platform;
    protected ?string $activationId;
    protected string $status;
    protected string $kind;

    public function __construct(
        int       $id,
        int       $orgId,
        string    $name,
        string    $siteUrl,
        string    $platform = 'wordpress',
        ?string   $activationId = null,
        string    $status = 'active',
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        string    $kind = PropertyKind::Site
    ) {
        $this->id = $id;
        $this->orgId = $orgId;
        $this->name = $name;
        $this->siteUrl = $siteUrl;
        $this->platform = $platform;
        $this->activationId = $activationId;
        $this->status = $status;
        $this->kind = PropertyKind::fromStored($kind);
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    public function getOrgId(): int
    {
        return $this->orgId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSiteUrl(): string
    {
        return $this->siteUrl;
    }

    public function getPlatform(): string
    {
        return $this->platform;
    }

    public function getActivationId(): ?string
    {
        return $this->activationId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** What kind of place this is: a {@see PropertyKind} value. */
    public function getKind(): string
    {
        return $this->kind;
    }

    /** Whether this is a shop people visit in person, with no website. */
    public function isStorefront(): bool
    {
        return $this->kind === PropertyKind::Storefront;
    }
}
