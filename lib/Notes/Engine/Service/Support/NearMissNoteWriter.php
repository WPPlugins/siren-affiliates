<?php

namespace Siren\Notes\Engine\Service\Support;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Throwable;

/**
 * Writes the notes that say a match was dropped: a program that lost, a sale
 * that arrived too late, a reward that was never issued.
 *
 * Every near-miss note goes through here, so each one follows the same rules.
 *
 *  - The note goes through {@see NoteCreateService}, which writes nothing
 *    while a historical write is under way, such as a store moving to Siren
 *    Cloud. A back-fill never stamps these notes with today's date.
 *  - A record is linked once, however many times the caller names it. The
 *    note shows in the activity of each record it links.
 *  - A note holds no personal data. A person's name, address or phone is
 *    never put in its details. The note links the collaborator or member
 *    instead, and the feed reads their name from the record.
 *  - A fault while writing is logged and goes no further, so a note can
 *    never stop a sale, a conversion or a payout.
 *
 * @see \Siren\Notes\Engine\Service\Listeners\RegisterNearMissNoteBlueprints Where each note's words live.
 */
class NearMissNoteWriter
{
    /** The most records of one kind a near-miss note links. */
    public const LINK_LIMIT = 10;

    public function __construct(
        protected NoteCreateService $notes,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param list<array{sourceId: int, sourceType: string}> $sources
     * @param array<string, scalar|null> $details
     */
    public function write(string $key, string $creationSource, int $creationSourceId, array $sources, array $details = []): void
    {
        try {
            $this->notes->createNote($key, $creationSource, $creationSourceId, self::unique($sources), $details);
        } catch (Throwable $e) {
            $this->logger->error('Could not write a near-miss note: ' . $e->getMessage(), ['exception' => $e, 'key' => $key]);
        }
    }

    /**
     * The links, each record once and no more than {@see LINK_LIMIT} of one
     * kind. A cap keeps one note to a bounded number of links, and the
     * records it leaves out still have the note in the feed of the sale or
     * program it is about.
     *
     * @param list<array{sourceId: int, sourceType: string}> $sources
     * @return list<array{sourceId: int, sourceType: string}>
     */
    public static function unique(array $sources): array
    {
        $seen = [];
        $perKind = [];
        $unique = [];

        foreach ($sources as $source) {
            $id = $source['sourceType'] . ':' . $source['sourceId'];
            $perKind[$source['sourceType']] ??= 0;

            if (isset($seen[$id]) || $perKind[$source['sourceType']] >= self::LINK_LIMIT) {
                continue;
            }

            $seen[$id] = true;
            $perKind[$source['sourceType']]++;
            $unique[] = $source;
        }

        return $unique;
    }
}
