<?php

namespace Siren\Notes\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;
use Siren\Notes\Core\Support\NoteWording;

/**
 * Registers the activity-feed templates for setting up programs and
 * distributors, by hand or from a recipe, and for inviting collaborators.
 *
 * `{programName}` and `{distributorName}` come from the records each note
 * links to. `{memberEmail}` names the member who did it: it is read from the
 * member the note links to when the note is shown, and reads "a member" when
 * that record is gone. A note stores no address. `{recipeName}` and
 * `{createdSummary}` are kept with the note ({@see \Siren\Notes\Core\Support\NoteDetails}).
 *
 * An invitation names no address. A note written before that kept the invited
 * address as `{invitedEmail}`, and it still reads as it did.
 *
 * @implements CanHandle<NoteBlueprintRegistryInitiated>
 */
class RegisterSetupNoteBlueprints implements CanHandle
{
    public const PROGRAM_CREATED = 'program_created';
    public const PROGRAM_CREATED_FROM_RECIPE = 'program_created_from_recipe';
    public const DISTRIBUTOR_CREATED = 'distributor_created';
    public const DISTRIBUTOR_CREATED_FROM_RECIPE = 'distributor_created_from_recipe';
    public const RECIPE_IMPORTED = 'recipe_imported';
    public const COLLABORATOR_INVITED = 'collaborator_invited';

    /**
     * A recipe's notes once they name who applied the recipe. `%s` is
     * " by {memberEmail}".
     */
    private const FROM_RECIPE_BY = [
        self::PROGRAM_CREATED_FROM_RECIPE => 'The program {programName} was created%s from the recipe {recipeName}.',
        self::DISTRIBUTOR_CREATED_FROM_RECIPE => 'The distributor {distributorName} was created%s from the recipe {recipeName}.',
        self::RECIPE_IMPORTED => 'The recipe {recipeName} was imported%s. It created {createdSummary}.',
    ];

    /**
     * Every template, by blueprint key.
     *
     * @return array<string, string>
     */
    public static function templates(): array
    {
        return [
            self::PROGRAM_CREATED => '{memberEmail} created the program {programName}.',
            self::PROGRAM_CREATED_FROM_RECIPE => 'The program {programName} was created from the recipe {recipeName}.',
            self::DISTRIBUTOR_CREATED => '{memberEmail} created the distributor {distributorName}.',
            self::DISTRIBUTOR_CREATED_FROM_RECIPE => 'The distributor {distributorName} was created from the recipe {recipeName}.',
            self::RECIPE_IMPORTED => 'The recipe {recipeName} was imported. It created {createdSummary}.',
            self::COLLABORATOR_INVITED => '{memberEmail} invited someone to join as a collaborator.',
        ];
    }

    /**
     * @param NoteBlueprintRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        foreach (self::templates() as $key => $template) {
            $event->addNote($key, fn(array $data) => self::wording($key, $template, $data));
        }
    }

    /**
     * A note's text. A recipe's notes name who applied it once the note
     * keeps that, and read as they did before for a note that does not.
     *
     * @param array<string, mixed> $data
     */
    public static function wording(string $key, string $template, array $data): string
    {
        if ($key === self::COLLABORATOR_INVITED && isset($data['invitedEmail']) && $data['invitedEmail'] !== '') {
            return '{memberEmail} invited {invitedEmail} to join as a collaborator.';
        }

        if (!isset(self::FROM_RECIPE_BY[$key])) {
            return $template;
        }

        $by = (new NoteWording($data))->by();

        return $by === '' ? $template : sprintf(self::FROM_RECIPE_BY[$key], $by);
    }
}
