<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Inbound\Service\Services\CouponCodeCatalogService;

/**
 * Reads the Property a coupon code request is for, the same way for every
 * integration.
 *
 * An inbound source's code is for the Property the request names, else the
 * only Property connected to the source ({@see ResolvesInboundProperty}). A
 * WordPress platform's code is for the connected site's Property the request
 * names, else the only connected site that runs it. Either way the Property
 * must be one the person may reach, and a WordPress platform's Property must
 * have a connected site.
 *
 * The Property may be named `property`. A `propertyId` works too, but on the
 * dashboard it also narrows the whole request to that Property, so a code
 * that names no Property, such as the one an edit replaces, would be out of
 * reach.
 *
 * @property CouponCodeCatalogService $catalog
 */
trait ResolvesCouponProperty
{
    use ResolvesInboundProperty;

    /**
     * @throws RestException 400 when no Property fits, 403 when the person may not change it, 409 when several do.
     */
    protected function couponTargetProperty(Request $request, string $store): ?int
    {
        $named = $request->getParam('property');

        if (($named !== null && $named !== '') && !$request->hasParam('propertyId')) {
            $request->setParam('propertyId', $named);
        }

        if (!CouponCodeCatalogService::isWordPressPlatform($store)) {
            $propertyId = $this->couponPropertyId($request, $store);
        } else {
            $this->useRequestedProperty($request);
            $propertyId = $this->propertyContext?->propertyId() ?? $this->onlyPropertyRunning($store);

            try {
                $runs = in_array($store, $this->catalog->integrationsOn($propertyId), true);
            } catch (DatastoreErrorException $e) {
                throw new RestException('Failed to load the property.', [], 500);
            }

            if (!$runs) {
                throw new RestException(
                    \esc_html(CouponCodeCatalogService::labelFor($store) . ' codes belong to a connected WordPress site. Choose the Property of a connected site.'),
                    ['param' => 'propertyId'],
                    400
                );
            }
        }

        if (!$this->catalog->reaches($propertyId)) {
            throw new RestException('You can change only the coupon codes of the Properties you can reach.', [], 403);
        }

        return $propertyId;
    }

    /**
     * The only Property that runs a WordPress platform.
     *
     * @throws RestException 400 when none does, 409 when several do.
     */
    protected function onlyPropertyRunning(string $store): int
    {
        try {
            $running = array_values(array_filter(
                $this->catalog->properties(),
                fn(array $property): bool => in_array($store, array_column($property['integrations'], 'slug'), true)
            ));
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the properties.', [], 500);
        }

        if (count($running) === 1) {
            return (int) $running[0]['id'];
        }

        if ($running === []) {
            throw new RestException(
                \esc_html(CouponCodeCatalogService::labelFor($store) . ' codes belong to a connected WordPress site, and none is connected. Connect the site first.'),
                ['param' => 'propertyId'],
                400
            );
        }

        throw new RestException(
            'More than one Property could hold this code. Choose which Property it is for.',
            ['propertyIds' => array_map(fn(array $property): int => (int) $property['id'], $running)],
            409
        );
    }
}
