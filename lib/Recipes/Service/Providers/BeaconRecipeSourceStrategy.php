<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Recipes\Core\Exceptions\RecipeFetchException;
use Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider;
use Siren\Recipes\Core\Interfaces\RecipeSourceStrategy;
use Siren\Recipes\Core\Traits\CanDescribeFetchFailure;

/**
 * Fetches recipe JSON from the Beacon recipe handoff service.
 *
 * Makes an unauthenticated GET request to Beacon's recipe endpoint.
 * Beacon returns the full recipe JSON payload, which this strategy
 * decodes and returns as a PHP array.
 *
 * @see \Siren\Recipes\Core\Interfaces\RecipeSourceStrategy
 * @see \Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider
 */
class BeaconRecipeSourceStrategy implements RecipeSourceStrategy
{
    use CanDescribeFetchFailure;

    protected FetchStrategy $fetchStrategy;
    protected RecipeSourceConfigProvider $configProvider;

    /**
     * @param FetchStrategy $fetchStrategy The HTTP fetch strategy
     * @param RecipeSourceConfigProvider $configProvider Provides the Beacon base URL
     */
    public function __construct(
        FetchStrategy $fetchStrategy,
        RecipeSourceConfigProvider $configProvider
    ) {
        $this->fetchStrategy = $fetchStrategy;
        $this->configProvider = $configProvider;
    }

    /**
     * Fetches a recipe payload from Beacon by ID.
     *
     * @param string $recipeId The unique recipe identifier
     * @return array The decoded recipe JSON as a PHP array
     * @throws RecipeFetchException If the fetch fails or returns unexpected data
     */
    public function fetch(string $recipeId): array
    {
        $url = $this->configProvider->getBeaconBaseUrl() . '/recipes/' . urlencode($recipeId);

        try {
            $response = $this->fetchStrategy->fetch(
                new FetchPayload($url, null, 'GET', ['Accept' => 'application/json'])
            );
        } catch (\Exception $e) {
            throw new RecipeFetchException(
                \esc_html('Failed to connect to Beacon: ' . $e->getMessage()),
                0,
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
                $e /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        $status = $response->getStatus();

        if ($status === 404) {
            throw new RecipeFetchException(\esc_html("Recipe '{$recipeId}' not found on Beacon."));
        }

        if ($status === 410) {
            throw new RecipeFetchException(\esc_html("Recipe '{$recipeId}' has already been applied."));
        }

        if ($status < 200 || $status >= 300) {
            $reason = $this->describeFetchFailure($response);

            if ($reason !== null) {
                // This message reaches the client (FetchRecipe returns it), so
                // it stays general. The reason rides along as the previous
                // exception, and the SaaS fetch strategy logs it as well.
                throw new RecipeFetchException(
                    \esc_html("The Beacon request for recipe '{$recipeId}' failed."),
                    0,
                    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
                    new \RuntimeException($reason) /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                );
            }

            throw new RecipeFetchException(
                \esc_html("Beacon returned HTTP {$status} when fetching recipe '{$recipeId}'."
            ));
        }

        try {
            $data = $response->getJson();
        } catch (\Exception $e) {
            throw new RecipeFetchException(
                \esc_html('Beacon returned invalid JSON for recipe ' . $recipeId),
                0,
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
                $e /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        if (empty($data)) {
            throw new RecipeFetchException(\esc_html('Beacon returned empty data for recipe ' . $recipeId));
        }

        return $data;
    }
}
