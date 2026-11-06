<?php

namespace Siren\Organizations\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Organizations\Core\Events\OrgSlugChanged;
use Throwable;

/**
 * Writes a note on the org's activity when an admin changes its slug: the old
 * slug, the new one, and who made the change. A failed note is logged and
 * never undoes the change.
 *
 * @implements CanHandle<Event>
 */
class CreateNoteForOrgSlugChanged implements CanHandle
{
    /** The note's blueprint key. Its wording is in RegisterCoreNoteBlueprints. */
    public const NOTE_KEY = 'org_slug_changed';

    public function __construct(
        protected NoteCreateService $notes,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof OrgSlugChanged) {
            return;
        }

        $orgId = $event->org->getId();
        $sources = [['sourceId' => $orgId, 'sourceType' => 'org']];

        if ($event->actingUserId > 0) {
            $sources[] = ['sourceId' => $event->actingUserId, 'sourceType' => 'user'];
        }

        try {
            $this->notes->createNote(self::NOTE_KEY, 'org', $orgId, $sources, [
                'previousSlug' => $event->previousSlug,
                'newSlug' => $event->org->getSlug(),
                'memberEmail' => CreateNoteForOrgRenamed::SOMEONE,
            ]);
        } catch (Throwable $e) {
            $this->logger->error('Could not note the slug change of org ' . $orgId . ': ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
