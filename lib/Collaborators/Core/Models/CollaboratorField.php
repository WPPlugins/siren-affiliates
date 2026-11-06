<?php

namespace Siren\Collaborators\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Database\Traits\WithModifiedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * One custom field a merchant keeps about a collaborator, such as the
 * affiliate id the collaborator had in another system.
 *
 * A collaborator holds each key once. The rules for keys and values live in
 * {@see \Siren\Collaborators\Core\Services\CollaboratorFields}.
 */
final class CollaboratorField implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithModifiedDate;

    public function __construct(
        int $id,
        private int $collaboratorId,
        private string $key,
        private string $value,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null
    ) {
        $this->id = $id;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? $this->createdDate;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getValue(): string
    {
        return $this->value;
    }
}
