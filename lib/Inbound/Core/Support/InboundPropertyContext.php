<?php

namespace Siren\Inbound\Core\Support;

/**
 * The Property an inbound request is for, once the request has named it.
 *
 * A webhook URL token and a storefront key each belong to one connection, and
 * so to one Property. The platform's auth middleware reads the owner off the
 * token or key and records its Property here. Everything that runs afterwards
 * in the request, such as the connection lookup, the visit token signing and
 * the claim, works for that Property without being told again.
 *
 * Resolve this class from the container, so the middleware and the code it
 * hands the request to share one instance.
 */
final class InboundPropertyContext
{
    private ?int $propertyId = null;

    /**
     * The Property the request is for, or null when it has not been named.
     */
    public function propertyId(): ?int
    {
        return $this->propertyId;
    }

    public function set(?int $propertyId): void
    {
        $this->propertyId = $propertyId !== null && $propertyId > 0 ? $propertyId : null;
    }

    /**
     * Runs work for a Property, then puts the earlier one back.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function runFor(?int $propertyId, callable $work): mixed
    {
        $previous = $this->propertyId;
        $this->set($propertyId);

        try {
            return $work();
        } finally {
            $this->propertyId = $previous;
        }
    }
}
