<?php

namespace Siren\Recipes\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Core\Interfaces\RecipeVariableTypeProvider;
use Siren\Recipes\Core\Models\RecipeVariables;
use Siren\Recipes\Service\Events\RecipeValidationRequested;
use Siren\Recipes\Service\Services\RecipeSchemaValidator;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Service\Services\CapabilityService;

/**
 * Checks a recipe's `variables` stanza, on every edition. The schema has
 * already checked each entry's shape and identifier.
 *
 * For each variable, in this order:
 *
 * 1. A type the plan does not cover is refused with the validator's
 *    PLAN_UPGRADE_REQUIRED error ({@see RecipeSchemaValidator::planUpgradeError()}),
 *    at `variables.{identifier}.type`. The capability a type needs is the
 *    one its stanza needs,
 *    `RecipeSchemaValidator::capabilityForStanza(RecipeVariables::STANDS_FOR[type])`,
 *    so an edition that does not ship the type can still name the plan. An
 *    unrestricted session (null entitlements) skips this check.
 * 2. Otherwise, a type no loaded domain registered
 *    ({@see RecipeVariableTypeProvider}) is refused with
 *    {@see RecipeSchemaValidator::buildUnknownValueError()} of kind
 *    {@see RecipeSchemaValidator::KIND_VARIABLE_TYPE}, at
 *    `variables.{identifier}.type`, listing the registered types.
 *
 *    A variable refused by check 1 or 2 gets no further check, so the
 *    person sees one error for it.
 * 3. An identifier that is also a key of the stanza its type stands for
 *    ({@see RecipeVariables::STANDS_FOR}) is refused at
 *    `variables.{identifier}`, since a reference to it could mean either.
 * 4. Each place outside a program limit that names the variable
 *    ({@see RecipeVariables::misplacedReferences()}) is refused at that
 *    place's path, with code {@see CODE_OUTSIDE_PROGRAM_LIMIT} and a
 *    `humanMessage` naming the variable and the place: ""Dealer program" is
 *    a variable. A recipe can name a variable only in a distributor's
 *    program limit, not in a program group's programs." The places read "a
 *    program group's programs", "a collaborator group's programs", "a
 *    collaborator's bindings" and "a mapping".
 * 5. A variable no program limit names ({@see RecipeVariables::references()})
 *    is refused at `variables.{identifier}`, unless check 4 refused it
 *    somewhere already. The person would be asked a question whose answer
 *    nothing uses.
 *
 * Each error has a `humanMessage` naming the variable by its `name`. A
 * reference that names neither a key nor a variable is refused where the
 * reference is, by the check that owns it: the program group check in
 * {@see RecipeSchemaValidator} and the program limit check in
 * {@see \Siren\Distributions\Service\Listeners\ValidateRecipeDistributors},
 * both of which accept the keys {@see RecipeVariables::keysFor()} returns,
 * so a variable named in a group's programs gets check 4's error alone.
 *
 * @implements CanHandle<RecipeValidationRequested>
 */
class ValidateRecipeVariables implements CanHandle
{
    /** The code of an error for a variable named outside a program limit. */
    public const CODE_OUTSIDE_PROGRAM_LIMIT = 'VARIABLE_OUTSIDE_PROGRAM_LIMIT';

    public function __construct(
        protected RecipeVariableTypeProvider $types,
        protected EntitlementTokenProvider $entitlements,
        protected CapabilityService $capabilities
    ) {
    }

    /** How each place outside a program limit reads in the refusal. */
    protected const PLACE_NOUNS = [
        RecipeVariables::PLACE_PROGRAM_GROUP_PROGRAMS => "a program group's programs",
        RecipeVariables::PLACE_COLLABORATOR_GROUP_PROGRAMS => "a collaborator group's programs",
        RecipeVariables::PLACE_COLLABORATOR_BINDING => "a collaborator's bindings",
        RecipeVariables::PLACE_MAPPING => 'a mapping',
    ];

    /**
     * @param RecipeValidationRequested $event
     */
    public function handle(Event $event): void
    {
        $recipe = $event->getRecipe();
        $variables = $recipe[RecipeVariables::STANZA] ?? null;

        if (!is_array($variables) || $variables === []) {
            return;
        }

        $validator = $event->getValidator();
        $tokens = $this->entitlements->getEntitlements();
        $references = RecipeVariables::references($recipe);
        $misplaced = RecipeVariables::misplacedReferences($recipe);
        $misplacedIdentifiers = array_column($misplaced, 'identifier', 'identifier');
        $errors = [];
        $refusedAtType = [];

        foreach ($variables as $identifier => $variable) {
            $identifier = (string) $identifier;
            $type = is_array($variable) ? ($variable['type'] ?? null) : null;

            // The schema refuses an entry that is not an object or has no
            // text type, so there is nothing more to say about it here.
            if (!is_string($type)) {
                $refusedAtType[$identifier] = true;
                continue;
            }

            $name = $this->nameOf($identifier, $variable);
            $stanza = RecipeVariables::STANDS_FOR[$type] ?? null;

            $typeError = $this->typeError($identifier, $name, $type, $stanza, $tokens, $validator);
            if ($typeError !== null) {
                $errors[] = $typeError;
                $refusedAtType[$identifier] = true;
                continue;
            }

            if ($stanza !== null && array_key_exists($identifier, $validator->entriesOf($recipe, $stanza))) {
                $errors[] = [
                    'path' => RecipeVariables::STANZA . ".{$identifier}",
                    'message' => "Variable '{$identifier}' shares its identifier with a key of the recipe's {$stanza}.",
                    'humanMessage' => sprintf(
                        '"%s" has the same identifier as one of the recipe\'s own %s, so a reference to it could mean either. Rename one of them.',
                        $name,
                        $stanza === 'programGroups' ? 'program groups' : 'programs'
                    ),
                ];
            }

            if (!isset($misplacedIdentifiers[$identifier]) && !in_array($identifier, $stanza === null ? [] : $references[$stanza], true)) {
                $errors[] = [
                    'path' => RecipeVariables::STANZA . ".{$identifier}",
                    'message' => "Variable '{$identifier}' is not named in any distributor's program limit.",
                    'humanMessage' => sprintf(
                        '"%s" is a variable nothing in the recipe uses. Name it in a distributor\'s program limit, or remove it.',
                        $name
                    ),
                ];
            }
        }

        foreach ($misplaced as $reference) {
            // A variable already refused at its type gets no second error.
            if (isset($refusedAtType[$reference['identifier']])) {
                continue;
            }

            $errors[] = [
                'path' => $reference['path'],
                'message' => "Variable '{$reference['identifier']}' is named outside a distributor's program limit.",
                'code' => self::CODE_OUTSIDE_PROGRAM_LIMIT,
                'humanMessage' => sprintf(
                    '"%s" is a variable. A recipe can name a variable only in a distributor\'s program limit, not in %s.',
                    $this->nameOf($reference['identifier'], $variables[$reference['identifier']] ?? null),
                    self::PLACE_NOUNS[$reference['place']] ?? $reference['place']
                ),
            ];
        }

        $event->addErrors($errors);
    }

    /**
     * The plan error or the unknown type error for a variable's type, or
     * null when the type is one this site's plan covers and a domain holds.
     *
     * @param string[]|null $tokens The plan's entitlement tokens, or null for an unrestricted session.
     * @return array{path: string, message: string, code: string, humanMessage: string, kind: string, capability: string, plan?: string|null}|null
     */
    protected function typeError(string $identifier, string $name, string $type, ?string $stanza, ?array $tokens, RecipeSchemaValidator $validator): ?array
    {
        $path = RecipeVariables::STANZA . ".{$identifier}.type";
        $capability = $stanza === null ? null : RecipeSchemaValidator::capabilityForStanza($stanza);

        if ($tokens !== null && $capability !== null && !$this->capabilities->grants($tokens, $capability)) {
            return $validator->planUpgradeError(
                $path,
                "Variable '{$identifier}' asks for a {$type}, which this site's plan does not include.",
                $capability
            );
        }

        if ($this->types->get($type) === null) {
            return $validator->buildUnknownValueError($path, RecipeSchemaValidator::KIND_VARIABLE_TYPE, $type, $this->types->getKeys());
        }

        return null;
    }

    /**
     * The variable's own name for a person to read, or its identifier when
     * it gives none.
     */
    protected function nameOf(string $identifier, mixed $variable): string
    {
        $name = is_array($variable) ? ($variable['name'] ?? null) : null;

        return is_string($name) && trim($name) !== '' ? trim($name) : $identifier;
    }
}
