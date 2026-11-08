<?php

namespace Siren\Organizations\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Organizations\Core\Events\OrgRenamed;
use Throwable;

/**
 * Writes a note on the org's activity when an admin renames it: the old name,
 * the new one, and who made the change.
 *
 * Both names are kept with the note, because the org record only holds the
 * current one. The note also links the admin, so it shows in their activity
 * and `{memberEmail}` reads their address when the note is shown. The note
 * stores no address, so it reads "a member" if their account is later
 * removed. A rename with no person behind it reads "Someone".
 *
 * A failed note is logged and never undoes the rename.
 *
 * @implements CanHandle<Event>
 */
class CreateNoteForOrgRenamed implements CanHandle
{
    /** The note's blueprint key. Its wording is in RegisterCoreNoteBlueprints. */
    public const NOTE_KEY = 'org_renamed';

    /** What `{memberEmail}` reads when no person renamed the org. */
    public const SOMEONE = ActingMember::SOMEONE;

    public function __construct(
        protected NoteCreateService $notes,
        protected LoggerStrategy $logger,
        protected ActingMember $member
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof OrgRenamed) {
            return;
        }

        $orgId = $event->org->getId();
        $sources = [['sourceId' => $orgId, 'sourceType' => 'org'], ...$this->member->sourcesForId($event->actingUserId)];

        try {
            $this->notes->createNote(self::NOTE_KEY, 'org', $orgId, $sources, [
                'previousName' => $event->previousName,
                'newName' => $event->org->getName(),
                'memberEmail' => $event->actingUserId > 0 ? ActingMember::A_MEMBER : self::SOMEONE,
            ]);
        } catch (Throwable $e) {
            $this->logger->error('Could not note the rename of org ' . $orgId . ': ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
