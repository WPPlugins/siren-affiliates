<?php

namespace Siren\Organizations\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Organizations\Core\Events\OrgRenamed;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Models\User;
use Throwable;

/**
 * Writes a note on the org's activity when an admin renames it: the old name,
 * the new one, and who made the change.
 *
 * Both names are kept with the note, because the org record only holds the
 * current one. The note also links the admin, so it shows in their activity
 * and `{memberEmail}` reads their address. The address is kept with the note
 * too, so it still names them if their account is later removed. A rename
 * with no person behind it reads "Someone".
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
    public const SOMEONE = 'Someone';

    public function __construct(
        protected NoteCreateService $notes,
        protected LoggerStrategy $logger,
        protected ?UserDatastore $users = null
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof OrgRenamed) {
            return;
        }

        $orgId = $event->org->getId();
        $sources = [['sourceId' => $orgId, 'sourceType' => 'org']];

        if ($event->actingUserId > 0) {
            $sources[] = ['sourceId' => $event->actingUserId, 'sourceType' => 'user'];
        }

        try {
            $this->notes->createNote(self::NOTE_KEY, 'org', $orgId, $sources, [
                'previousName' => $event->previousName,
                'newName' => $event->org->getName(),
                'memberEmail' => self::memberEmail($this->users, $event->actingUserId),
            ]);
        } catch (Throwable $e) {
            $this->logger->error('Could not note the rename of org ' . $orgId . ': ' . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The address of the member who made a change, to keep with its note, or
     * "Someone" when no member did or their record cannot be read.
     */
    public static function memberEmail(?UserDatastore $users, int $userId): string
    {
        if ($users === null || $userId <= 0) {
            return self::SOMEONE;
        }

        try {
            $user = $users->find($userId);
        } catch (Throwable $e) {
            return self::SOMEONE;
        }

        $email = $user instanceof User ? trim($user->getEmail()) : '';

        return $email !== '' ? $email : self::SOMEONE;
    }
}
