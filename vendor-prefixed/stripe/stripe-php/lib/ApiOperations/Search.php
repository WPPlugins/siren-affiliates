<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Stripe\ApiOperations;

/**
 * Trait for searchable resources.
 *
 * This trait should only be applied to classes that derive from StripeObject.
 */
trait Search
{
    /**
     * @param string $searchUrl
     * @param null|array $params
     * @param null|array|string $opts
     *
     * @throws \Siren\Vendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return \Siren\Vendor\Stripe\SearchResult of ApiResources
     */
    protected static function _searchResource($searchUrl, $params = null, $opts = null)
    {
        return static::_requestPage($searchUrl, \Siren\Vendor\Stripe\SearchResult::class, $params, $opts);
    }
}
