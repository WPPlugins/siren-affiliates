<?php

namespace Siren\Organizations\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Org implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $name;
    protected string $slug;
    /**
     * An org closed because its founder never confirmed their email. Its
     * data is kept for a while so support can reopen it, and nothing runs for
     * it. Only `reopen-org` brings it back.
     */
    public const STATUS_CLOSED = 'closed';

    /** An org that has chosen no time zone reads its days in UTC. */
    public const DEFAULT_TIME_ZONE = 'UTC';

    protected string $status;
    protected string $apiKey;
    protected string $apiSecret;

    /*
     * These carry defaults on the property itself, not only in the constructor.
     * Cloud keeps orgs in its Redis cache as serialized objects for an hour, and
     * PHP restores a cached object without calling the constructor. An org
     * cached before a field was added comes back with only the property's own
     * default. Without one, reading the field throws "must not be accessed
     * before initialization", which is what the logo fields did on production
     * for the hour after they shipped. Give any field added later a default
     * here too.
     */
    protected string $timeZone = self::DEFAULT_TIME_ZONE;
    protected ?string $logoKey = null;
    protected ?string $logoUrl = null;

    public function __construct(
        int       $id,
        string    $name,
        string    $slug,
        string    $status,
        string    $apiKey,
        string    $apiSecret,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        string $timeZone = self::DEFAULT_TIME_ZONE,
        ?string $logoKey = null,
        ?string $logoUrl = null,
    ) {
        $this->timeZone = $timeZone;
        $this->logoKey = $logoKey;
        $this->logoUrl = $logoUrl;
        $this->id = $id;
        $this->name = $name;
        $this->slug = $slug;
        $this->status = $status;
        $this->apiKey = $apiKey;
        $this->apiSecret = $apiSecret;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    /**
     * The IANA name of the zone the org reads its days in. Only reads use it,
     * and nothing stored moves when it changes.
     */
    public function getTimeZone(): string
    {
        return $this->timeZone;
    }

    /**
     * The stored logo's name in Cloud's org image store, or null when the org
     * has none. Only the logo setter reads it, to delete the old image.
     */
    public function getLogoKey(): ?string
    {
        return $this->logoKey;
    }

    /**
     * Where a browser loads the org's logo: an https address, or a path on
     * Siren's own host. Null when the org has none, and every mark shows the
     * org's initials. A public display attribute, like the name.
     */
    public function getLogoUrl(): ?string
    {
        return $this->logoUrl;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    public function getApiSecret(): string
    {
        return $this->apiSecret;
    }
}
