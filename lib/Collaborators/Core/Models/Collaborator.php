<?php

namespace Siren\Collaborators\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Collaborator implements DataModel, HasSingleIntIdentity
{
    /**
     * The longest values these fields can store. The database storage sizes
     * its columns from these, and the REST routes validate against them, so
     * the two cannot drift apart.
     */
    public const FULL_NAME_LENGTH = 255;
    public const NICKNAME_LENGTH = 255;
    public const EMAIL_LENGTH = 255;
    public const STATUS_LENGTH = 255;

    /**
     * The status of someone who was sent an invitation and has not accepted
     * it. They are on the collaborator list so the merchant sees who they
     * invited, but they are not a collaborator yet: they have no referral
     * code, earn nothing, and are left out of reports, payouts and exports.
     * Accepting gives them the status the invitation names.
     */
    public const INVITED = 'invited';

    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    protected string $status;
    protected string $fullName;
    protected string $nickname;

    protected string $email;

    /**
     * Whether a program pays them money or they applied for one, as Siren
     * Cloud said on a read by id. Null when it didn't say, and on every
     * record read from a database. Never written.
     */
    protected ?bool $paysMoney = null;

    /**
     * @param int $id
     * @param string $status
     * @param string $fullName
     * @param string $nickname
     * @param string $email
     * @param ?DateTime $createdDate
     * @param ?DateTime $modifiedDate
     */
    public function __construct(
        int       $id,
        string    $status,
        string    $fullName,
        string    $nickname,
        string    $email,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        ?bool     $paysMoney = null
    )
    {
        $this->paysMoney = $paysMoney;
        $this->id = $id;
        $this->status = $status;
        $this->fullName = $fullName;
        $this->nickname = $nickname;
        $this->email = $email;
        $this->modifiedDate = $modifiedDate ?? new DateTime();
        $this->createdDate = $createdDate ?? clone $this->modifiedDate;
    }

    /**
     * Whether a connected store's collaborator screens, wp-admin and portal
     * are for this record. A real record has a status, and the id-only answer
     * Siren Cloud gives a store that merely maps an account to a collaborator
     * has none. A collaborator Siren Cloud says no program pays money is a
     * buyer paid in points, who gets no role and no dashboard, as on a
     * standalone store (AE13: the programs alone decide). An answer that
     * doesn't say reads as before.
     */
    public function isForCollaboratorScreens(): bool
    {
        return $this->status !== '' && $this->paysMoney !== false;
    }

    public function paysMoney(): ?bool
    {
        return $this->paysMoney;
    }

    /**
     * Gets the status
     * @return ?string
     */
    public function getStatus(): ?string
    {
        return $this->status;
    }

    /**
     * Gets the full name
     * @return ?string
     */
    public function getFullName(): ?string
    {
        return $this->fullName;
    }

    /**
     * Gets the nickname
     * @return ?string
     */
    public function getNickname(): ?string
    {
        return $this->nickname;
    }

    /**
     * Gets the email
     * @return ?string
     */
    public function getEmail(): ?string
    {
        return $this->email;
    }
}