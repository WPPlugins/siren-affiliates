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

    protected string $status;
    protected string $apiKey;
    protected string $apiSecret;

    public function __construct(
        int       $id,
        string    $name,
        string    $slug,
        string    $status,
        string    $apiKey,
        string    $apiSecret,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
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
