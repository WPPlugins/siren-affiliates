<?php

namespace Siren\Recipes\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Recipes\Core\Interfaces\RecipeVariableTypeProvider;
use Siren\Recipes\Core\Models\RecipeImportOptions;
use Siren\Recipes\Core\Models\RecipeVariableAnswers;
use Siren\Recipes\Core\Models\RecipeVariables;
use Siren\Recipes\Service\Exceptions\RecipeVariableAnswersRefused;
use Siren\Recipes\Service\Models\RecipeValidationErrors;

/**
 * Checks the answers to a recipe's variables and turns them into the
 * records they name. Every way of applying a recipe goes through here: the
 * apply route's {@see \Siren\Recipes\Service\Middleware\RecipeVariableAnswersMiddleware},
 * the import job's setup phase, which checks again just before anything is
 * created, and the generator's scenario runner.
 *
 * It checks what it needs itself and assumes nothing about validation,
 * because the demo applier enqueues a recipe it never validated. A variable
 * whose entry is not an object, whose `type` is not text, or whose type
 * {@see RecipeVariableTypeProvider::get()} does not return is an error at
 * `variableAnswers.{identifier}`, never a dereference of null. A missing or
 * blank `name` reads as the identifier.
 *
 * @phpstan-import-type RecipeError from RecipeValidationErrors
 */
class RecipeVariableAnswerResolver
{
    public function __construct(
        protected RecipeVariableTypeProvider $types
    ) {
    }

    /**
     * What is wrong with the answers, one error per problem, empty when they
     * can be used. Each error's `path` is `variableAnswers.{identifier}`,
     * with a developer `message` and a `humanMessage` that names the
     * variable by its `name`:
     *
     * - A variable of a type this build doesn't hold: "This recipe asks for
     *   "Gadget", a kind of record this site can't provide. Import a
     *   different recipe.". Its answer, if any, is not looked up.
     * - A variable with no answer, or an answer of 0: "Choose the program
     *   for "Dealer program".", with the type's noun.
     * - An answer whose id is no record of the variable's type that the
     *   caller may use ({@see \Siren\Recipes\Core\Interfaces\RecipeVariableType::existingIds()}).
     *   An id of another kind of record, an id that does not exist, a
     *   program in the trash and an id from another organization read the
     *   same: "The program chosen for "Dealer program" no longer exists in
     *   this account.". The wizard's card asks for another choice itself.
     * - An answer whose identifier is no variable of the recipe: "This
     *   import answers "x", which the recipe doesn't ask about.".
     *
     * Each type's ids are looked up in one call.
     *
     * @param array<mixed> $recipe The recipe, validated or not.
     * @param array<string, int> $answers Record id by variable identifier, as {@see \Siren\Recipes\Core\Models\RecipeImportOptions::variableAnswersFrom()} reads them.
     * @return list<RecipeError>
     * @throws DatastoreErrorException When a lookup fails. Never read as "no such record".
     */
    public function errors(array $recipe, array $answers): array
    {
        return $this->check($recipe, $answers)['errors'];
    }

    /**
     * The answers as the records they name, by variable identifier, each
     * with its variable's type. A recipe with no variables and no answers
     * resolves to no answers.
     *
     * @param array<mixed> $recipe The recipe, validated or not.
     * @param array<string, int> $answers
     * @throws RecipeVariableAnswersRefused When {@see errors()} finds any problem, carrying those errors.
     * @throws DatastoreErrorException When a lookup fails.
     */
    public function resolve(array $recipe, array $answers): RecipeVariableAnswers
    {
        ['errors' => $errors, 'resolved' => $resolved] = $this->check($recipe, $answers);

        if ($errors !== []) {
            throw new RecipeVariableAnswersRefused(
                \esc_html(implode(' ', array_map(static fn (array $error): string => $error['humanMessage'] ?? $error['message'], $errors))),
                $errors /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        return new RecipeVariableAnswers($resolved);
    }

    /**
     * The existing records an import is linked to, one row per answered
     * variable in recipe order, for the import's result screen: the
     * variable's identifier and name, the record's type and id, and the
     * record's name as it reads now. Each type's names are read in one
     * call through the type's scoped read, so only records of the caller's
     * own scope are named. A record the read no longer finds reads as
     * "Program 12" style text.
     *
     * @param array<mixed> $recipe
     * @return list<array{key: string, name: string, type: string, id: int, recordName: string}>
     * @throws DatastoreErrorException When a name read fails.
     */
    public function linkedRecords(array $recipe, RecipeVariableAnswers $answers): array
    {
        $variables = is_array($recipe[RecipeVariables::STANZA] ?? null) ? $recipe[RecipeVariables::STANZA] : [];
        $idsByType = [];

        foreach ($answers->byKey as $answer) {
            $idsByType[$answer['type']][$answer['id']] = $answer['id'];
        }

        $recordNames = [];
        $nouns = [];
        foreach ($idsByType as $typeId => $ids) {
            $type = $this->types->get((string) $typeId);
            $nouns[$typeId] = $type?->getNoun() ?? (string) $typeId;
            $recordNames[$typeId] = $type === null ? [] : $type->namesOf(array_values($ids));
        }

        $rows = [];
        foreach ($variables as $identifier => $variable) {
            $identifier = (string) $identifier;
            $answer = $answers->byKey[$identifier] ?? null;

            if ($answer === null) {
                continue;
            }

            $recordName = trim($recordNames[$answer['type']][$answer['id']] ?? '');

            $rows[] = [
                'key' => $identifier,
                'name' => $this->nameOf($identifier, $variable),
                'type' => $answer['type'],
                'id' => $answer['id'],
                'recordName' => $recordName === '' ? ucfirst($nouns[$answer['type']]) . ' ' . $answer['id'] : $recordName,
            ];
        }

        return $rows;
    }

    /**
     * The errors in recipe order, then the answers to no variable, and the
     * answers that name a usable record.
     *
     * @param array<mixed> $recipe
     * @param array<string, int> $answers
     * @return array{errors: list<RecipeError>, resolved: array<string, array{type: string, id: int}>}
     * @throws DatastoreErrorException
     */
    protected function check(array $recipe, array $answers): array
    {
        $variables = is_array($recipe[RecipeVariables::STANZA] ?? null) ? $recipe[RecipeVariables::STANZA] : [];
        $errors = [];
        $toLookUp = [];
        $names = [];

        foreach ($variables as $identifier => $variable) {
            $identifier = (string) $identifier;
            $names[$identifier] = $name = $this->nameOf($identifier, $variable);
            $typeId = is_array($variable) && is_string($variable['type'] ?? null) ? $variable['type'] : null;
            $type = $typeId === null ? null : $this->types->get($typeId);

            if ($typeId === null || $type === null) {
                $errors[$identifier] = $this->error(
                    $identifier,
                    "Variable '{$identifier}' is of a type this site does not provide.",
                    sprintf('This recipe asks for "%s", a kind of record this site can\'t provide. Import a different recipe.', $name)
                );
                continue;
            }

            $id = $answers[$identifier] ?? 0;

            if ($id < 1) {
                $errors[$identifier] = $this->error(
                    $identifier,
                    "Variable '{$identifier}' has no answer.",
                    sprintf('Choose the %s for "%s".', $type->getNoun(), $name)
                );
                continue;
            }

            $toLookUp[$typeId]['type'] = $type;
            $toLookUp[$typeId]['answers'][$identifier] = $id;
        }

        $resolved = [];

        foreach ($toLookUp as $typeId => ['type' => $type, 'answers' => $byIdentifier]) {
            $existing = array_flip($type->existingIds(array_values(array_unique($byIdentifier))));

            foreach ($byIdentifier as $identifier => $id) {
                if (isset($existing[$id])) {
                    $resolved[$identifier] = ['type' => (string) $typeId, 'id' => $id];
                    continue;
                }

                $errors[$identifier] = $this->error(
                    $identifier,
                    "Variable '{$identifier}' answers {$typeId} {$id}, which is no record the caller may use.",
                    sprintf(
                        'The %1$s chosen for "%2$s" no longer exists in this account.',
                        $type->getNoun(),
                        $names[$identifier]
                    )
                );
            }
        }

        // Keep the person's reading order: the recipe's variables first.
        $ordered = array_values(array_filter(array_map(
            static fn (string $identifier): ?array => $errors[$identifier] ?? null,
            array_keys($names)
        )));

        foreach (array_keys($answers) as $identifier) {
            $identifier = (string) $identifier;

            if (!array_key_exists($identifier, $names)) {
                $ordered[] = $this->error(
                    $identifier,
                    "Answer '{$identifier}' names no variable of the recipe.",
                    sprintf('This import answers "%s", which the recipe doesn\'t ask about.', $identifier)
                );
            }
        }

        return ['errors' => $ordered, 'resolved' => $resolved];
    }

    /**
     * @return RecipeError
     */
    protected function error(string $identifier, string $message, string $humanMessage): array
    {
        return [
            'path' => RecipeImportOptions::VARIABLE_ANSWERS_PARAM . ".{$identifier}",
            'message' => $message,
            'humanMessage' => $humanMessage,
        ];
    }

    /**
     * The variable's own name, or its identifier when it gives none.
     */
    protected function nameOf(string $identifier, mixed $variable): string
    {
        $name = is_array($variable) ? ($variable['name'] ?? null) : null;

        return is_string($name) && trim($name) !== '' ? trim($name) : $identifier;
    }
}
