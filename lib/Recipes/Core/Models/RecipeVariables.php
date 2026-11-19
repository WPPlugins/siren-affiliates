<?php

namespace Siren\Recipes\Core\Models;

/**
 * What a recipe's `variables` stanza means, read from the recipe array alone,
 * so the validator and every domain read it the same way on every edition.
 *
 * A variable is a placeholder for a record the site already has. The recipe
 * names it under an identifier of its own, and other stanzas refer to that
 * identifier exactly as they refer to one of the recipe's own keys:
 *
 * ```json
 * "variables": {
 *   "dealer_program": { "type": "program", "name": "Dealer program", "help": "The program whose sales earn the bonus." }
 * },
 * "distributors": { "dealer_bonus": { "engagementTypes": [{ "type": "awardedSale", "triggerArgs": { "programs": ["dealer_program"] } }] } }
 * ```
 *
 * At launch a recipe may name a variable only in a distributor's program
 * limit ({@see references()}). Every other place that resolves a program key
 * is refused for a variable ({@see misplacedReferences()}).
 *
 * The person importing the recipe says which record each variable ties to.
 * The answers travel beside the recipe in the import options
 * ({@see RecipeImportOptions::VARIABLE_ANSWERS_PARAM}), and the recipe itself
 * is never rewritten.
 *
 * @see docs/architecture/recipe-variables.md
 */
final class RecipeVariables
{
    public const STANZA = 'variables';

    public const TYPE_PROGRAM = 'program';
    public const TYPE_PROGRAM_GROUP = 'programGroup';

    /**
     * The recipe stanza whose keys each type stands in for. A variable of
     * type `program` may be named wherever the recipe names one of its own
     * `programs` keys. A type left out of this map stands in for nothing.
     *
     * @var array<string, string>
     */
    public const STANDS_FOR = [
        self::TYPE_PROGRAM => 'programs',
        self::TYPE_PROGRAM_GROUP => 'programGroups',
    ];

    /** What a variable identifier may hold. The schema holds the same pattern. */
    public const IDENTIFIER_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/';

    /**
     * The places other than a program limit that resolve a program key, by
     * the name {@see misplacedReferences()} reports. A recipe may not name a
     * variable at any of them at launch.
     */
    public const PLACE_PROGRAM_GROUP_PROGRAMS = 'programGroupPrograms';
    public const PLACE_COLLABORATOR_GROUP_PROGRAMS = 'collaboratorGroupPrograms';
    public const PLACE_COLLABORATOR_BINDING = 'collaboratorBinding';
    public const PLACE_MAPPING = 'mapping';

    /**
     * The keys a reference to `$stanza` may name: the recipe's own keys of
     * that stanza, then the identifiers of the variables whose type stands
     * for it ({@see STANDS_FOR}), then the identifiers of the variables whose
     * type stands for no stanza, each once, in recipe order.
     *
     * A variable whose `type` is unknown, missing or not text already carries
     * an error at its type, so a reference to it is passed here and the
     * person sees one error, not a second one at the reference.
     *
     * For example, with programs `dealers`, a `program` variable
     * `dealer_program` and a `gadget` variable `widget`,
     * keysFor($recipe, 'programs') is `['dealers', 'dealer_program', 'widget']`.
     *
     * @param array<mixed> $recipe
     * @return list<string>
     */
    public static function keysFor(array $recipe, string $stanza): array
    {
        $keys = [];

        foreach (is_array($recipe[$stanza] ?? null) ? $recipe[$stanza] : [] as $key => $unused) {
            $keys[(string) $key] = true;
        }

        $standingForNothing = [];

        foreach (self::variablesOf($recipe) as $identifier => $variable) {
            $standsFor = self::standsFor($variable);

            if ($standsFor === $stanza) {
                $keys[$identifier] = true;
            } elseif ($standsFor === null) {
                $standingForNothing[] = $identifier;
            }
        }

        foreach ($standingForNothing as $identifier) {
            $keys[$identifier] = true;
        }

        return array_map('strval', array_keys($keys));
    }

    /**
     * The keys the recipe names in a distributor's program limit, the one
     * place a variable may be named at launch, by the stanza each belongs to:
     * `distributors.{key}.engagementTypes.{i}.triggerArgs.programs` names
     * `programs` keys, and `.programGroups` names `programGroups` keys.
     *
     * Each key once per stanza, in the order first named. Entries that are
     * not arrays and keys that are not text are passed over. Both stanzas are
     * always present in the answer, as empty lists when nothing names them.
     *
     * @param array<mixed> $recipe
     * @return array{programs: list<string>, programGroups: list<string>}
     */
    public static function references(array $recipe): array
    {
        $named = ['programs' => [], 'programGroups' => []];

        foreach (self::arrayAt($recipe, 'distributors') as $distributor) {
            foreach (self::arrayAt($distributor, 'engagementTypes') as $engagementType) {
                $triggerArgs = self::arrayAt($engagementType, 'triggerArgs');

                foreach (array_keys($named) as $stanza) {
                    foreach (self::arrayAt($triggerArgs, $stanza) as $key) {
                        if (is_string($key)) {
                            $named[$stanza][$key] = true;
                        }
                    }
                }
            }
        }

        return [
            'programs' => array_map('strval', array_keys($named['programs'])),
            'programGroups' => array_map('strval', array_keys($named['programGroups'])),
        ];
    }

    /**
     * Each place outside a program limit that names one of the recipe's
     * variables, in recipe order. These places resolve a program key through
     * the same lookups a limit uses, but they write to the record they find:
     * a program group adds it as a member, a collaborator group binds it, a
     * collaborator binding enrolls people in it and a mapping links it to an
     * outside id. A variable there would change a live program the merchant
     * already has, so validation refuses it at the path given.
     *
     * - `programGroups.{key}.programs.{i}`, {@see PLACE_PROGRAM_GROUP_PROGRAMS}.
     * - `collaboratorGroups.{key}.programKeys.{i}`, {@see PLACE_COLLABORATOR_GROUP_PROGRAMS}.
     * - `collaborators.{key}.bindings.{i}.targetKey` when `targetType` is
     *   `program`, {@see PLACE_COLLABORATOR_BINDING}.
     * - `mappings.{i}.localKey` when `localType` is `program`, {@see PLACE_MAPPING}.
     *
     * A key counts when it is the identifier of a variable of any type and
     * not also a key of the `programs` stanza.
     *
     * @param array<mixed> $recipe
     * @return list<array{path: string, identifier: string, place: string}>
     */
    public static function misplacedReferences(array $recipe): array
    {
        $variables = array_diff_key(self::variablesOf($recipe), self::arrayAt($recipe, 'programs'));

        if ($variables === []) {
            return [];
        }

        $found = [];
        $note = static function (mixed $key, string $path, string $place) use ($variables, &$found): void {
            if (is_string($key) && array_key_exists($key, $variables)) {
                $found[] = ['path' => $path, 'identifier' => $key, 'place' => $place];
            }
        };

        foreach (self::arrayAt($recipe, 'programGroups') as $groupKey => $group) {
            foreach (self::arrayAt($group, 'programs') as $i => $key) {
                $note($key, "programGroups.{$groupKey}.programs.{$i}", self::PLACE_PROGRAM_GROUP_PROGRAMS);
            }
        }

        foreach (self::arrayAt($recipe, 'collaboratorGroups') as $groupKey => $group) {
            foreach (self::arrayAt($group, 'programKeys') as $i => $key) {
                $note($key, "collaboratorGroups.{$groupKey}.programKeys.{$i}", self::PLACE_COLLABORATOR_GROUP_PROGRAMS);
            }
        }

        foreach (self::arrayAt($recipe, 'collaborators') as $collaboratorKey => $collaborator) {
            foreach (self::arrayAt($collaborator, 'bindings') as $i => $binding) {
                if (is_array($binding) && ($binding['targetType'] ?? null) === 'program') {
                    $note($binding['targetKey'] ?? null, "collaborators.{$collaboratorKey}.bindings.{$i}.targetKey", self::PLACE_COLLABORATOR_BINDING);
                }
            }
        }

        foreach (self::arrayAt($recipe, 'mappings') as $i => $mapping) {
            if (is_array($mapping) && ($mapping['localType'] ?? null) === 'program') {
                $note($mapping['localKey'] ?? null, "mappings.{$i}.localKey", self::PLACE_MAPPING);
            }
        }

        return $found;
    }

    /**
     * The recipe's variables by identifier, each entry as written. Empty when
     * the stanza is missing or is not an object.
     *
     * @param array<mixed> $recipe
     * @return array<string, mixed>
     */
    protected static function variablesOf(array $recipe): array
    {
        $variables = [];

        foreach (self::arrayAt($recipe, self::STANZA) as $identifier => $variable) {
            $variables[(string) $identifier] = $variable;
        }

        return $variables;
    }

    /**
     * The stanza a variable entry stands for, or null when its type is
     * missing, not text, or one {@see STANDS_FOR} doesn't hold.
     */
    protected static function standsFor(mixed $variable): ?string
    {
        $type = is_array($variable) ? ($variable['type'] ?? null) : null;

        return is_string($type) ? (self::STANDS_FOR[$type] ?? null) : null;
    }

    /**
     * `$value[$key]` when `$value` is an array holding an array there, else
     * an empty array, so a malformed recipe reads as having nothing there.
     *
     * @return array<mixed>
     */
    protected static function arrayAt(mixed $value, string $key): array
    {
        return is_array($value) && is_array($value[$key] ?? null) ? $value[$key] : [];
    }
}
