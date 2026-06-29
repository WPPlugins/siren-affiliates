<?php

namespace Siren\Recipes\Core\Exceptions;

use Exception;

/**
 * Thrown when a recipe fails validation.
 *
 * Carries a structured array of validation errors, each with a 'path'
 * identifying the invalid field and a 'message' describing the problem.
 *
 * @see \Siren\Recipes\Service\Services\RecipeSchemaValidator::validate()
 */
class RecipeValidationException extends Exception
{
    /** @var array<int, array{path: string, message: string}> */
    protected array $errors;

    /**
     * @param array<int, array{path: string, message: string}> $errors Validation errors.
     * @param string $message Optional custom message.
     */
    public function __construct(array $errors, string $message = 'Recipe validation failed.')
    {
        parent::__construct($message);
        $this->errors = $errors;
    }

    /**
     * Get the structured validation errors.
     *
     * @return array<int, array{path: string, message: string}>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
