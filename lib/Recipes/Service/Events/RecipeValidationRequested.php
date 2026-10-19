<?php

namespace Siren\Recipes\Service\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Recipes\Service\Models\RecipeValidationErrors;
use Siren\Recipes\Service\Services\RecipeSchemaValidator;

/**
 * Broadcast after {@see RecipeSchemaValidator} checks a recipe against the
 * registries every edition ships, so a feature whose recipe stanza holds ids
 * from its own registries can check them too, such as the distribution
 * resolvers a `distributors` entry names.
 *
 * Listeners report problems in the validator's error shape, built with the
 * validator's own helpers so every error reads alike.
 *
 * @phpstan-import-type RecipeError from RecipeValidationErrors
 */
final class RecipeValidationRequested implements Event
{
    private readonly RecipeValidationErrors $errors;

    /**
     * The stanzas a loaded domain took charge of.
     *
     * @var \ArrayObject<string, true>
     */
    private readonly \ArrayObject $handled;

    /**
     * @param array<mixed> $recipe
     */
    public function __construct(
        private readonly array $recipe,
        private readonly RecipeSchemaValidator $validator
    ) {
        $this->errors = new RecipeValidationErrors();
        /** @var \ArrayObject<string, true> $handled */
        $handled = new \ArrayObject();
        $this->handled = $handled;
    }

    /**
     * @return array<mixed>
     */
    public function getRecipe(): array
    {
        return $this->recipe;
    }

    public function getValidator(): RecipeSchemaValidator
    {
        return $this->validator;
    }

    /**
     * @param array<int, RecipeError> $errors
     */
    public function addErrors(array $errors): void
    {
        $this->errors->add($errors);
    }

    /**
     * @return list<RecipeError>
     */
    public function getErrors(): array
    {
        return $this->errors->all();
    }

    /**
     * Says the listener's domain applies this stanza, so the validator does
     * not refuse it as a feature this edition lacks.
     *
     * @see RecipeSchemaValidator::EDITION_STANZAS
     */
    public function handles(string $stanza): void
    {
        $this->handled[$stanza] = true;
    }

    public function isHandled(string $stanza): bool
    {
        return isset($this->handled[$stanza]);
    }

    public static function getId(): string
    {
        return 'recipe_validation_requested';
    }
}
