<?php

namespace Siren\Collaborators\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

class Alias implements DataModel
{
    protected string $code;
    protected string $type;
    protected int $collaboratorId;
    protected DateTime $issuedDate;

    public function __construct(string $code, string $type, int $collaboratorId, DateTime $issuedDate)
    {
        $this->code = $code;
        $this->type = $type;
        $this->collaboratorId = $collaboratorId;
        $this->issuedDate = $issuedDate;
    }

    /**
     * Returns the alias code identifier.
     *
     * @return string The unique code for this alias.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    public function getIssuedDate(): DateTime
    {
        return $this->issuedDate;
    }

    public function getIdentity(): array
    {
        return [
            'code' => $this->code,
            'type' => $this->type,
            'collaboratorId' => $this->collaboratorId,
            'dateIssued' => InstanceProvider::get(DateFormatterService::class)->getDateStringOrNull($this->issuedDate)
        ];
    }
}