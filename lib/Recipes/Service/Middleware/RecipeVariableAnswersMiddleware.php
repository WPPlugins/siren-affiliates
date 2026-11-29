<?php

namespace Siren\Recipes\Service\Middleware;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Recipes\Service\Services\RecipeImportRequestReader;
use Siren\Recipes\Service\Services\RecipeVariableAnswerResolver;

/**
 * Refuses an apply whose answers to the recipe's variables can't be used,
 * before the route enqueues anything.
 *
 * It runs on `POST /recipes/apply` after {@see RecipeValidationMiddleware},
 * so the recipe is known to be valid. It reads the recipe and the
 * `variableAnswers` option through {@see RecipeImportRequestReader} and asks
 * {@see RecipeVariableAnswerResolver::errors()}. Any error answers 422 in the
 * validation middleware's shape: context type `RECIPE_VALIDATION_FAILED` and
 * the `errors` list, each at `variableAnswers.{identifier}`.
 *
 * A failed lookup answers 500 after logging, never 422 and never a pass.
 * The preview route does not run it, since the wizard previews a recipe
 * before the person has answered.
 */
class RecipeVariableAnswersMiddleware implements Middleware
{
    public function __construct(
        protected RecipeVariableAnswerResolver $answers,
        protected RecipeImportRequestReader $reader,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @throws RestException 422 when an answer can't be used, 500 when a lookup failed.
     */
    public function process(Request $request): void
    {
        $params = $request->getParams();

        try {
            $errors = $this->answers->errors($this->reader->recipe($params), $this->reader->options($params)->variableAnswers);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            throw new RestException('Something went wrong when checking the records this recipe uses.', [], 500);
        }

        if ($errors !== []) {
            throw new RestException(
                'Recipe validation failed.',
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured REST error context returned as JSON; never echoed as HTML.
                ['type' => 'RECIPE_VALIDATION_FAILED', 'errors' => $errors], /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                422
            );
        }
    }
}
