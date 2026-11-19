<?php

namespace Siren\Recipes\Service\Exceptions;

use Siren\Recipes\Service\Models\RecipeValidationErrors;

/**
 * The answers to a recipe's variables can't be used: a variable has no
 * answer, an answer names no record of the variable's type that the caller
 * may use, or an answer names no variable. Nothing has been created when it
 * is thrown. The message names the first problem in words a merchant reads.
 *
 * @phpstan-import-type RecipeError from RecipeValidationErrors
 */
class RecipeVariableAnswersRefused extends \RuntimeException
{
    /**
     * @param list<RecipeError> $errors One per problem, in the recipe validator's shape.
     */
    public function __construct(string $message, protected readonly array $errors = [])
    {
        parent::__construct($message);
    }

    /**
     * @return list<RecipeError>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
