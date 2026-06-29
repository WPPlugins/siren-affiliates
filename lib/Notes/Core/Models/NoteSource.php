<?php

namespace Siren\Notes\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

final class NoteSource implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    protected int $noteId;
    protected int $sourceId;
    protected string $sourceType;

    public function __construct(
        int    $id,
        int    $noteId,
        int    $sourceId,
        string $sourceType
    )
    {
        $this->id = $id;
        $this->noteId = $noteId;
        $this->sourceId = $sourceId;
        $this->sourceType = $sourceType;
    }

    public function getNoteId(): int
    {
        return $this->noteId;
    }

    public function getSourceId(): int
    {
        return $this->sourceId;
    }

    public function getSourceType(): string
    {
        return $this->sourceType;
    }
}
