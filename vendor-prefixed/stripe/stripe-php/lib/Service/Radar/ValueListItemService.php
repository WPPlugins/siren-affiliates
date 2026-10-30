<?php

// File generated from our OpenAPI spec

namespace Siren\Vendor\Stripe\Service\Radar;

/**
 * @phpstan-import-type RequestOptionsArray from \Stripe\Util\RequestOptions
 * @psalm-import-type RequestOptionsArray from \Stripe\Util\RequestOptions
 *
 * @license MIT
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */
class ValueListItemService extends \Siren\Vendor\Stripe\Service\AbstractService
{
    /**
     * Returns a list of <code>ValueListItem</code> objects. The objects are sorted in
     * descending order by creation date, with the most recently created object
     * appearing first.
     *
     * @param null|array $params
     * @param null|RequestOptionsArray|\Siren\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @throws \Siren\Vendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return \Siren\Vendor\Stripe\Collection<\Stripe\Radar\ValueListItem>
     */
    public function all($params = null, $opts = null)
    {
        return $this->requestCollection('get', '/v1/radar/value_list_items', $params, $opts);
    }

    /**
     * Creates a new <code>ValueListItem</code> object, which is added to the specified
     * parent value list.
     *
     * @param null|array $params
     * @param null|RequestOptionsArray|\Siren\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @throws \Siren\Vendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return \Siren\Vendor\Stripe\Radar\ValueListItem
     */
    public function create($params = null, $opts = null)
    {
        return $this->request('post', '/v1/radar/value_list_items', $params, $opts);
    }

    /**
     * Deletes a <code>ValueListItem</code> object, removing it from its parent value
     * list.
     *
     * @param string $id
     * @param null|array $params
     * @param null|RequestOptionsArray|\Siren\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @throws \Siren\Vendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return \Siren\Vendor\Stripe\Radar\ValueListItem
     */
    public function delete($id, $params = null, $opts = null)
    {
        return $this->request('delete', $this->buildPath('/v1/radar/value_list_items/%s', $id), $params, $opts);
    }

    /**
     * Retrieves a <code>ValueListItem</code> object.
     *
     * @param string $id
     * @param null|array $params
     * @param null|RequestOptionsArray|\Siren\Vendor\Stripe\Util\RequestOptions $opts
     *
     * @throws \Siren\Vendor\Stripe\Exception\ApiErrorException if the request fails
     *
     * @return \Siren\Vendor\Stripe\Radar\ValueListItem
     */
    public function retrieve($id, $params = null, $opts = null)
    {
        return $this->request('get', $this->buildPath('/v1/radar/value_list_items/%s', $id), $params, $opts);
    }
}
