<?php

namespace Siren\Organizations\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Organizations\Core\Events\OrgSlugChanged;
use Throwable;

/**
 * Writes a note on the org's activity when an admin changes its slug: the old
 * slug, the new one, and who made the change. The event names the member, so
 * the note links them and stores no address. A change with no member behind
 * it reads "the system". A failed note is logged and never undoes the change.
 *
 * @implements CanHandle<Event>
 */
class CreateNoteForOrgSlugChanged implements CanHandle
{
    /** The note's blueprint key. Its wording is in RegisterCoreNoteBlueprints. */
    public const NOTE_KEY = 'org_slug_changed';

    public function __construct(
        protected NoteCreateService $notes,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof OrgSlugChanged) {
            return;
        }

        $orgId = $event->org->getId();
        $sources = [['sourceId' => $orgId, 'sourceType' => 'org'], ...$this->member->sourcesForId($event->actingUserId)];

        try {
            $this->notes->createNote(self::NOTE_KEY, 'org', $orgId, $sources, [
                'previousSlug' => $event->previousSlug,
                'newSlug' => $event->org->getSlug(),
            ] + $this->member->detailsForId($event->actingUserId));
        } catch (Throwable $e) {
            $this->logger->error('Could not note the slug change of org ' . $orgId . ': ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
