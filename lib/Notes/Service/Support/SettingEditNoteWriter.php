<?php

namespace Siren\Notes\Service\Support;

use Siren\Core\Interfaces\UnitOfWork;
use Siren\Notes\Core\Listeners\RegisterSettingEditNoteBlueprints as Blueprints;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Core\Support\SettingEdits;

/**
 * Writes the notes for a record that a member edited or deleted.
 *
 * Every note names who acted and links the record, so it shows in the
 * record's activity. The note links the member who acted and stores no
 * address. The address is read from the member's record when the note is
 * shown, and the note reads "a member" when that record is gone. An edit with
 * no member behind it, such as one a scheduled task made, reads as the
 * system's.
 *
 * Every note keeps the record's name as a fallback beside the values, because
 * a program group is deleted outright and the record it links to is then gone.
 * The record's own name wins while the record exists. The name is fitted after
 * the values, so it ends in an ellipsis before any value is dropped, and a name
 * with no room is replaced by the record's number. A note never shows a bare
 * placeholder.
 *
 * The notes of one call are written in a unit of their own. On Siren Cloud a
 * save runs in a database transaction, and a failed write anywhere inside it
 * would undo the save, even when the code that wrote the note caught the
 * error. A unit inside a unit undoes only its own writes and throws, so a
 * failed note is thrown from here and the caller logs it, and the save stays.
 */
class SettingEditNoteWriter
{
    /** What `{memberEmail}` reads when no member is acting. */
    public const SYSTEM = ActingMember::SYSTEM;

    /** What a note stores when a member acted. The linked member supplies who when the note is shown. */
    public const A_MEMBER = ActingMember::A_MEMBER;

    /** The placeholder each record type's name fills. */
    private const NAME_DETAILS = [
        Blueprints::PROGRAM => 'programName',
        Blueprints::PROGRAM_GROUP => 'programGroupName',
        Blueprints::DISTRIBUTOR => 'distributorName',
    ];

    public function __construct(
        protected NoteCreateService $notes,
        protected ActingMember $member,
        protected UnitOfWork $unitOfWork
    ) {
    }

    /**
     * One note for each setting that differs between the two lists.
     *
     * A save that changed nothing writes nothing. When the old or new value
     * would not be stored whole, the note names the setting and leaves the
     * values out.
     *
     * @param string $subject The record type: program, program_group or distributor.
     * @param array<string, string> $before The settings before the save, by label.
     * @param array<string, string> $after The settings after it.
     * @param list<array{sourceId: int, sourceType: string}> $links Other records every note links.
     * @return int How many notes were written.
     * @throws \Throwable When a note could not be written. None of this call's notes are kept.
     */
    public function writeChanges(string $subject, int $recordId, array $before, array $after, array $links = []): int
    {
        $changes = SettingEdits::changes($before, $after);

        if ($changes === []) {
            return 0;
        }

        $name = trim((string) ($after['name'] ?? $before['name'] ?? ''));

        $this->unitOfWork->run(function () use ($subject, $recordId, $changes, $links, $name): void {
            foreach ($changes as $change) {
                [$key, $values] = $this->shape($subject, $recordId, $name, $change);

                $this->insert($key, $subject, $recordId, $links, $values);
            }
        });

        return count($changes);
    }

    /**
     * One note for a record's creation, keeping the record's name as a fallback.
     *
     * @param list<array{sourceId: int, sourceType: string}> $links
     * @throws \Throwable When the note could not be written.
     */
    public function writeCreated(string $key, string $subject, int $recordId, string $name, array $links = []): void
    {
        $details = $this->nameDetail($key, $this->actor(), $subject, $recordId, $name);

        $this->unitOfWork->run(fn() => $this->insert($key, $subject, $recordId, $links, $details));
    }

    /**
     * One note for a record's deletion, keeping the name the record had.
     *
     * The record is gone when the note is read, so its name cannot come from
     * the record. The name is kept whole when it fits, and otherwise as whole
     * characters ending in an ellipsis. A record whose name could not be read
     * is named by its number.
     *
     * @param string $nameDetail The placeholder the template reads the name from.
     * @param list<array{sourceId: int, sourceType: string}> $links
     * @throws \Throwable When the note could not be written.
     */
    public function writeDeleted(string $key, string $subject, int $recordId, string $nameDetail, string $name, array $links = []): void
    {
        $name = trim($name);
        $name = $name === '' ? '#' . $recordId : SettingEdits::fitName($key, $this->actor(), $nameDetail, $name);

        $this->unitOfWork->run(fn() => $this->insert($key, $subject, $recordId, $links, [$nameDetail => $name]));
    }

    /**
     * The details that name who acted: "a member" when one did, or the system.
     * The linked member supplies who when the note is shown.
     *
     * @return array<string, string>
     */
    public function actor(): array
    {
        return ['memberEmail' => $this->member->current() === null ? self::SYSTEM : self::A_MEMBER];
    }

    /**
     * @param list<array{sourceId: int, sourceType: string}> $links
     * @param array<string, string> $details
     */
    protected function insert(string $key, string $subject, int $recordId, array $links, array $details): void
    {
        $this->notes->createNote(
            $key,
            $subject,
            $recordId,
            [['sourceId' => $recordId, 'sourceType' => $subject], ...$links, ...$this->member->sources()],
            $this->actor() + $details
        );
    }

    /**
     * The blueprint key and details for one changed setting.
     *
     * @param array{label: string, old: string, new: string} $change
     * @return array{0: string, 1: array<string, string>}
     */
    protected function shape(string $subject, int $recordId, string $name, array $change): array
    {
        $details = ['settingLabel' => $change['label']];
        $withValues = $details + ['oldValue' => $change['old'], 'newValue' => $change['new']];

        $shape = match (true) {
            $change['old'] === SettingEdits::NONE => Blueprints::SET,
            $change['new'] === SettingEdits::NONE => Blueprints::CLEARED,
            default => Blueprints::CHANGED,
        };

        $key = Blueprints::key($subject, $shape);

        // The actor and the setting's name ride in the same content as the
        // values, so all of them must be stored whole for the values to show.
        // A free-text value is never stored, whatever it holds.
        if (!SettingEdits::isFreeText($change['label']) && SettingEdits::isWords($change['old']) && SettingEdits::isWords($change['new']) && SettingEdits::readable($key, $this->actor() + $withValues)) {
            return [$key, $withValues + $this->nameDetail($key, $this->actor() + $withValues, $subject, $recordId, $name)];
        }

        $key = Blueprints::key($subject, Blueprints::EDITED);

        return [$key, $details + $this->nameDetail($key, $this->actor() + $details, $subject, $recordId, $name)];
    }

    /**
     * The record's name as a fallback detail, fitted to what is left beside
     * the other details. A name with no room, or none, is the record's number.
     *
     * @param array<string, scalar|null> $others
     * @return array<string, string>
     */
    protected function nameDetail(string $key, array $others, string $subject, int $recordId, string $name): array
    {
        $detail = self::NAME_DETAILS[$subject];
        $fitted = $name === '' ? '' : SettingEdits::fitName($key, $others, $detail, $name);

        return [$detail => $fitted === '' || $fitted === SettingEdits::ELLIPSIS ? '#' . $recordId : $fitted];
    }
}
