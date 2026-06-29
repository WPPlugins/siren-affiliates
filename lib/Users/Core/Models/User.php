<?php

namespace Siren\Users\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class User implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $email;
    protected string $passwordHash;
    protected string $status;

    public function __construct(
        int       $id,
        string    $email,
        string    $passwordHash,
        string    $status,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->email = $email;
        $this->passwordHash = $passwordHash;
        $this->status = $status;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    /**
     * Gets the user's email address.
     *
     * @return string
     */
    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * Gets the user's hashed password.
     *
     * @return string
     */
    public function getPasswordHash(): string
    {
        return $this->passwordHash;
    }

    /**
     * Gets the user's status.
     *
     * @return string
     */
    public function getStatus(): string
    {
        return $this->status;
    }
}
