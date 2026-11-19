<?php

namespace Siren\Notes\Service\Services;

use Siren\Notes\Core\Interfaces\SharedNotes;

/**
 * The binding of {@see SharedNotes} outside Siren Cloud: no note is ever
 * shared, because the share choice is Cloud only (decision 7).
 */
final class NoSharedNotes implements SharedNotes
{
    public function sharedWith(int $collaboratorId, array $noteIds): array
    {
        return [];
    }

    public function noteIdsSharedWith(int $collaboratorId, ?array $before, int $limit): array
    {
        return [];
    }
}
