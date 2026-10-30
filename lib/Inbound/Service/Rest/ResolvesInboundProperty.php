<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundPropertyResolver;

/**
 * Reads the Property a connection endpoint is for.
 *
 * The Property-scoped routes (`/properties/{propertyId}/integrations/{sourceSlug}`)
 * carry it in the path. The older routes (`/inbound/{sourceSlug}`) may carry it
 * as a `propertyId` parameter, and without one they act on the only Property
 * that fits. Either way the Property is checked against the current org, then
 * recorded in {@see InboundPropertyContext}, which the connection service reads
 * when a call does not name a Property itself.
 *
 * @property InboundPropertyContext|null $propertyContext
 * @property InboundPropertyResolver|null $propertyResolver
 */
trait ResolvesInboundProperty
{
    /**
     * Records the requested Property for the rest of the request.
     *
     * @throws RestException 400 when the id is not a positive number, 404 when the org has no such Property.
     */
    protected function useRequestedProperty(Request $request): void
    {
        $raw = $request->getParam('propertyId');

        if ($raw === null || $raw === '') {
            return;
        }

        if (!is_numeric($raw) || (int) $raw <= 0 || (string) (int) $raw !== (string) $raw) {
            throw new RestException('The property must be a positive number.', [], 400);
        }

        $propertyId = (int) $raw;

        try {
            if ($this->propertyResolver !== null && !$this->propertyResolver->belongs($propertyId)) {
                throw new RestException('Property not found.', [], 404);
            }
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the property.', [], 500);
        }

        $this->propertyContext?->set($propertyId);
    }

    /**
     * Like {@see self::useRequestedProperty()}, and when the request names no
     * Property, picks the only one that has the source, so a log or a list is
     * never read across several Properties by accident.
     *
     * @throws RestException 409 when several Properties have the source and the request names none.
     */
    protected function useRequestedOrOnlyProperty(Request $request, string $sourceSlug): void
    {
        $this->useRequestedProperty($request);

        if ($this->propertyContext === null || $this->propertyResolver === null || $this->propertyContext->propertyId() !== null) {
            return;
        }

        try {
            $this->propertyContext->set($this->propertyResolver->forRead($sourceSlug));
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the property.', [], 500);
        }
    }

    /**
     * The Property a coupon code is for: the one the request names, else the
     * only one with the source. Null when the org has none with it, which keeps
     * the code under the older, source-only spelling.
     *
     * @throws RestException 409 when several Properties have the source and the request names none.
     */
    protected function couponPropertyId(Request $request, string $store): ?int
    {
        $this->useRequestedOrOnlyProperty($request, $store);

        return $this->propertyContext?->propertyId();
    }

    /**
     * The 409 for a call that did not say which Property and has several to choose from.
     */
    protected function propertyChoiceRequired(PropertyRequiredException $e): RestException
    {
        return new RestException($e->getMessage(), ['propertyIds' => $e->getPropertyIds()], 409);
    }
}
