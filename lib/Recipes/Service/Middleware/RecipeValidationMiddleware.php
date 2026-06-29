<?php

namespace Siren\Recipes\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Recipes\Service\Services\RecipeSchemaValidator;

/**
 * Middleware that validates the recipe payload before the controller runs.
 *
 * Validates the raw request params as a recipe schema, short-circuiting with a 422
 * response if validation fails. By the time the controller runs, the recipe is
 * guaranteed valid against Siren's live registries.
 *
 * @see \Siren\Recipes\Service\Services\RecipeSchemaValidator::validate()
 * @see \Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware
 */
class RecipeValidationMiddleware implements Middleware
{
    protected RecipeSchemaValidator $validator;

    /**
     * @param RecipeSchemaValidator $validator The schema validator to use.
     */
    public function __construct(RecipeSchemaValidator $validator)
    {
        $this->validator = $validator;
    }

    /**
     * Validate the recipe payload from the request.
     *
     * Runs the recipe schema validator against the request parameters.
     * Throws a RestException with 422 status if validation fails.
     *
     * @param Request $request The incoming request containing the recipe payload.
     * @return void
     * @throws RestException When recipe validation fails.
     */
    public function process(Request $request): void
    {
        $errors = $this->validator->validate($request->getParams());

        if (!empty($errors)) {
            throw new RestException(
                'Recipe validation failed.',
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
                ['type' => 'RECIPE_VALIDATION_FAILED', 'errors' => $errors],
                422
            );
        }
    }
}
