<?php

namespace Siren\Memberships\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Membership implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected int $userId;
    protected int $orgId;
    protected string $role;
    protected string $status;

    /**
     * @param int $id
     * @param int $userId
     * @param int $orgId
     * @param string $role
     * @param string $status
     * @param DateTime|null $createdDate
     * @param DateTime|null $modifiedDate
     */
    public function __construct(
        int       $id,
        int       $userId,
        int       $orgId,
        string    $role,
        string    $status,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->userId = $userId;
        $this->orgId = $orgId;
        $this->role = $role;
        $this->status = $status;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    /**
     * Gets the user ID this membership belongs to.
     *
     * @return int
     */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /**
     * Gets the site ID this membership is scoped to.
     *
     * @return int
     */
    public function getOrgId(): int
    {
        return $this->orgId;
    }

    /**
     * Gets the role for this membership.
     *
     * @return string
     */
    public function getRole(): string
    {
        return $this->role;
    }

    /**
     * Gets the status of this membership.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }
}
