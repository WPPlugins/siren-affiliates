<?php

namespace Siren\Inbound\Service\Services;

use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * Runs work as one Property's inbound activity.
 *
 * A webhook or a storefront visit names its Property through the auth
 * middleware, which sets the inbound Property and the write Property for the
 * request. Work that runs outside a request, such as the sweep that settles
 * held orders or the replay of a delivery that waited while the engine was
 * paused, has to set them again for each record it settles. The write
 * Property is what stamps the transactions, engagements and other records the
 * work writes with the Property they belong to.
 */
class InboundPropertyScope
{
    public function __construct(
        protected InboundPropertyContext $inbound,
        protected PropertyContextProvider $properties
    ) {
    }

    /**
     * @template T
     * @param int|null $propertyId The Property, or null to run with none.
     * @param callable(): T $work
     * @return T
     */
    public function run(?int $propertyId, callable $work): mixed
    {
        $previousWrite = $this->properties->getWritePropertyId();

        $this->properties->setWritePropertyId($propertyId);

        try {
            return $this->inbound->runFor($propertyId, $work);
        } finally {
            $this->properties->setWritePropertyId($previousWrite);
        }
    }
}
