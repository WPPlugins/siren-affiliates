<?php

namespace Siren\Notes\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * Text a handwritten note used to say, kept when its author changed it or when
 * it was deleted.
 *
 * It holds the text, the id of the member who wrote it and when they did. The
 * member is read from their record when the version is shown, so a version
 * stores nothing about them, as a note does not.
 *
 * It belongs to the note it was a version of. When that note is deleted its
 * versions move to the note that records the deletion, so they always belong
 * to a row that exists and that a feed lists.
 *
 * @see \Siren\Notes\Service\Services\HandwrittenNoteService
 */
final class NoteVersion implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    public function __construct(
        int $id,
        protected int $noteId,
        protected string $body,
        protected ?int $memberId = null,
        protected ?DateTime $writtenDate = null
    ) {
        $this->id = $id;
    }

    public function getNoteId(): int
    {
        return $this->noteId;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * The member who wrote this text, or null when no member was linked.
     */
    public function getMemberId(): ?int
    {
        return $this->memberId;
    }

    public function getWrittenDate(): ?DateTime
    {
        return $this->writtenDate;
    }
}
