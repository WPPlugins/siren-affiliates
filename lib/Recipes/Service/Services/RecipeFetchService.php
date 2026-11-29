<?php

namespace Siren\Recipes\Service\Services;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy;
use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;
use Siren\Recipes\Core\Exceptions\RecipeFetchException;
use Siren\Recipes\Core\Interfaces\RecipeSecretProvider;
use Siren\Recipes\Core\Interfaces\RecipeSourceStrategy;

/**
 * Bridges JWT tokens to recipe data.
 *
 * Decodes and verifies a JWT token using HMAC-SHA256 signature verification,
 * extracts the recipe ID, then delegates to the RecipeSourceStrategy to fetch
 * the full recipe payload. Caches fetched recipes so they survive page refreshes
 * without requiring a re-fetch from Beacon.
 *
 * @see \Siren\Recipes\Core\Interfaces\RecipeSourceStrategy
 * @see \Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy
 * @see \Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy
 */
class RecipeFetchService
{
    private const CACHE_TTL_SECONDS = 86400; // 24 hours

    protected RecipeSourceStrategy $sourceStrategy;
    protected JwtStrategy $jwtStrategy;
    protected RecipeSecretProvider $secretProvider;
    protected CacheStrategy $cache;

    /**
     * @param RecipeSourceStrategy $sourceStrategy The strategy for fetching recipe data
     * @param JwtStrategy $jwtStrategy The JWT strategy for decoding and verifying tokens
     * @param RecipeSecretProvider $secretProvider Provides the secret key for JWT verification
     * @param CacheStrategy $cache The cache strategy for storing fetched recipes
     */
    public function __construct(
        RecipeSourceStrategy $sourceStrategy,
        JwtStrategy $jwtStrategy,
        RecipeSecretProvider $secretProvider,
        CacheStrategy $cache
    ) {
        $this->sourceStrategy = $sourceStrategy;
        $this->jwtStrategy = $jwtStrategy;
        $this->secretProvider = $secretProvider;
        $this->cache = $cache;
    }

    /**
     * Fetch recipe data from a JWT token.
     *
     * Verifies the JWT signature using HMAC-SHA256, extracts the recipeId from
     * the payload, checks the cache for a previously fetched recipe, and falls
     * back to the RecipeSourceStrategy on cache miss. Caches the result for 24 hours.
     *
     * @param string $jwt The JWT token containing the recipe ID
     * @return array The recipe data array
     * @throws RecipeFetchException When the token is invalid, missing recipeId, or fetch fails
     *
     * @see \Siren\Vendor\PHPNomad\Auth\Interfaces\JwtStrategy::decode
     */
    public function fetchFromToken(string $jwt): array
    {
        try {
            $payload = $this->jwtStrategy->decode($jwt, $this->secretProvider->getRecipeJwtSecret());
        } catch (JwtException $e) {
            throw new RecipeFetchException(
                \esc_html('Invalid recipe token: ' . $e->getMessage()),
                (int) $e->getCode(), /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
                $e /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        $recipeId = $payload['recipeId'] ?? null;

        if ($recipeId === null) {
            throw new RecipeFetchException('JWT payload missing recipeId');
        }

        $cacheKey = 'recipe_' . $recipeId;

        // Try to get from cache first
        if ($this->cache->exists($cacheKey)) {
            try {
                return $this->cache->get($cacheKey);
            } catch (CachedItemNotFoundException $e) {
                // Cache miss, fall through to source strategy
            }
        }

        try {
            $recipe = $this->sourceStrategy->fetch((string) $recipeId);
        } catch (RecipeFetchException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new RecipeFetchException(
                \esc_html('Failed to fetch recipe: ' . $e->getMessage()),
                (int) $e->getCode(), /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $previous carries exception chaining; never echoed.
                $e /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        // Include the recipeId so downstream consumers can reference it
        $recipe['recipeId'] = (string) $recipeId;

        // Cache the result
        $this->cache->set($cacheKey, $recipe, self::CACHE_TTL_SECONDS);

        return $recipe;
    }
}
