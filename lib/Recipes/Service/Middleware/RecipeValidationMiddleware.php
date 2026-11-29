<?php

namespace Siren\Recipes\Service\Middleware;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Recipes\Service\Services\RecipeImportRequestReader;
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
    protected RecipeImportRequestReader $reader;

    /**
     * @param RecipeSchemaValidator $validator The schema validator to use.
     * @param RecipeImportRequestReader $reader Reads the recipe out of the request, without its import options.
     */
    public function __construct(RecipeSchemaValidator $validator, RecipeImportRequestReader $reader)
    {
        $this->validator = $validator;
        $this->reader = $reader;
    }

    /**
     * Validate the recipe payload from the request.
     *
     * Runs the recipe schema validator against the recipe the request
     * carries, as its import options shape it, so the options themselves
     * never count as unknown recipe keys and a configuration-only import is
     * judged without the people it leaves out.
     * Throws a RestException with 422 status if validation fails.
     *
     * @param Request $request The incoming request containing the recipe payload.
     * @return void
     * @throws RestException When recipe validation fails.
     */
    public function process(Request $request): void
    {
        $errors = $this->validator->validate($this->reader->recipe($request->getParams()));

        if (!empty($errors)) {
            throw new RestException(
                'Recipe validation failed.',
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
                ['type' => 'RECIPE_VALIDATION_FAILED', 'errors' => $errors], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                422
            );
        }
    }
}
