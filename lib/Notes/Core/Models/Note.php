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
    protected ?string $body;
    protected ?DateTime $editedDate;

    public function __construct(
        int       $id,
        string    $content,
        string    $creationSource,
        ?int      $creationSourceId = null,
        ?Datetime $createdDate = null,
        ?string   $body = null,
        ?Datetime $editedDate = null
    )
    {
        $this->id = $id;
        $this->content = $content;
        $this->creationSource = $creationSource;
        $this->creationSourceId = $creationSourceId;
        $this->createdDate = $createdDate;
        $this->body = $body;
        $this->editedDate = $editedDate;
    }

    /**
     * A note is identified by its id alone.
     *
     * The datastore deletes and caches a record by its identity, and it builds
     * the delete query from every field in it. A note's content is free text.
     * Content with a `?` in it, such as a blueprint key's `key?name=value`
     * details, is read as a placeholder by the query layer and no longer
     * matches the stored row, so the delete removed nothing and said nothing.
     *
     * @inheritDoc
     */
    public function getIdentity(): array
    {
        return ['id' => $this->id];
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

    /**
     * What a member wrote, for a handwritten note. Null for every other note.
     */
    public function getBody(): ?string
    {
        return $this->body;
    }

    /**
     * When a member last changed what they wrote, or null when it was never changed.
     */
    public function getEditedDate(): ?DateTime
    {
        return $this->editedDate;
    }

}
