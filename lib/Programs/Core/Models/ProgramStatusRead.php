<?php

namespace Siren\Programs\Core\Models;

/**
 * What ProgramStatusGuard read about a stored program when it allowed a save:
 * its status, and whether it had ever gone live by that status and the
 * `notYetLive` mark (ProgramStatusTransitions::everLive()).
 *
 * The caller hands it to ProgramStatusWriter::write(), which writes only while
 * the program still holds this status, and decides from it whether the write
 * takes the program live for the first time. Both reads happen while the
 * caller holds the program (ProgramSaveLock), so no other save can change
 * either before the write.
 */
final class ProgramStatusRead
{
    public function __construct(
        protected readonly string $status,
        protected readonly bool $everLive
    ) {
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function everLive(): bool
    {
        return $this->everLive;
    }
}
