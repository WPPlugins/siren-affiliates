<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * Registers the activity-feed templates for editing, deleting and (for program
 * groups) creating a program, a program group or a distributor.
 *
 * Each setting a save changed is its own note, in one of four shapes: changed
 * from one value to another, set for the first time, cleared, or changed with
 * no values, which is how a note reads when its values are too long to keep
 * whole. {@see key()} gives the blueprint key for a record type and shape.
 *
 * `{memberEmail}` names who acted. It is read from the member the note links
 * when the note is shown, and reads "a member" when that record is gone, or
 * "the system" when no member was acting. `{settingLabel}`, `{oldValue}` and `{newValue}`
 * are kept with the note ({@see \Siren\Notes\Core\Support\NoteDetails}). The name of
 * the record comes from the record the note links to, for an edit or a
 * creation, and is kept with the note only for a deletion, since the record is
 * gone then.
 *
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterSettingEditNoteBlueprints implements CanHandle
{
    public const PROGRAM = 'program';
    public const PROGRAM_GROUP = 'program_group';
    public const DISTRIBUTOR = 'distributor';

    public const CHANGED = 'changed';
    public const SET = 'set';
    public const CLEARED = 'cleared';
    public const EDITED = 'edited';

    public const PROGRAM_DELETED = 'program_deleted';
    public const PROGRAM_GROUP_CREATED = 'program_group_created';
    public const PROGRAM_GROUP_DELETED = 'program_group_deleted';
    public const DISTRIBUTOR_DELETED = 'distributor_deleted';

    /**
     * What each record type is called in a note, and the placeholder for its name.
     */
    private const SUBJECTS = [
        self::PROGRAM => ['the program {programName}', 'program'],
        self::PROGRAM_GROUP => ['the program group {programGroupName}', 'program_group'],
        self::DISTRIBUTOR => ['the distributor {distributorName}', 'distributor'],
    ];

    /**
     * The blueprint key for a setting change on a record type.
     *
     * @param string $subject One of {@see PROGRAM}, {@see PROGRAM_GROUP} or {@see DISTRIBUTOR}.
     * @param string $shape One of {@see CHANGED}, {@see SET}, {@see CLEARED} or {@see EDITED}.
     */
    public static function key(string $subject, string $shape): string
    {
        return self::SUBJECTS[$subject][1] . '_setting_' . $shape;
    }

    /**
     * Every template, by blueprint key.
     *
     * @return array<string, string>
     */
    public static function templates(): array
    {
        $templates = [
            self::PROGRAM_GROUP_CREATED => '{memberEmail} created the program group {programGroupName}.',
            self::PROGRAM_DELETED => '{memberEmail} deleted the program {programName}.',
            self::PROGRAM_GROUP_DELETED => '{memberEmail} deleted the program group {programGroupName}.',
            self::DISTRIBUTOR_DELETED => '{memberEmail} deleted the distributor {distributorName}.',
        ];

        foreach (self::SUBJECTS as $subject => [$name]) {
            $templates[self::key($subject, self::CHANGED)] = '{memberEmail} changed the {settingLabel} of ' . $name . ' from {oldValue} to {newValue}.';
            $templates[self::key($subject, self::SET)] = '{memberEmail} set the {settingLabel} of ' . $name . ' to {newValue}.';
            $templates[self::key($subject, self::CLEARED)] = '{memberEmail} cleared the {settingLabel} of ' . $name . '. It was {oldValue}.';
            $templates[self::key($subject, self::EDITED)] = '{memberEmail} changed the {settingLabel} of ' . $name . '.';
        }

        return $templates;
    }

    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        foreach (self::templates() as $key => $template) {
            $event->addNote($key, fn(array $data) => $template);
        }
    }
}
