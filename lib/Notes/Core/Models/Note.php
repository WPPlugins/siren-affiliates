<?php

namespace Siren\Notes\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class Note implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;

    protected string $content;
    protected string $creationSource;
    protected ?int $creationSourceId;

    public function __construct(
        int       $id,
        string    $content,
        string    $creationSource,
        ?int      $creationSourceId = null,
        ?Datetime $createdDate = null
    )
    {
        $this->id = $id;
        $this->content = $content;
        $this->creationSource = $creationSource;
        $this->creationSourceId = $creationSourceId;
        $this->createdDate = $createdDate;
    }

    /**
     * @inheritDoc
     */
    public function getIdentity(): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'creationSource' => $this->creationSource,
            'creationSourceId' => $this->creationSourceId,
            'dateCreated' => $this->getCreatedDate()->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Returns the unique identifier for this note.
     *
     * @return int
     */
    public function getId(): int
    {
        return $this->id;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getCreationSource(): string
    {
        return $this->creationSource;
    }

    public function getCreationSourceId(): ?int
    {
        return $this->creationSourceId;
    }

}