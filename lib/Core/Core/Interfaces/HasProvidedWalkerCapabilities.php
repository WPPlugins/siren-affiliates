<?php

namespace Siren\Core\Core\Interfaces;

/**
 * Marker for registry items that declare which walker-step capability
 * ids their iteration produces. Used by structure resolvers (the
 * `flat` resolver in Plus, the `linearChain` + `parentChild` resolvers
 * in Pro) to advertise what their directional walkers yield, so the
 * program-edit calc picker can filter calc strategies whose
 * `RequiresWalkerCapabilities` aren't a subset.
 *
 * Capability ids are opaque strings here — the actual vocabulary
 * lives in the tier that owns the capabilities (Pro's
 * `WalkerCapability` enum today). This interface stays in Core so
 * the registry interceptor can surface the field without importing
 * from a higher tier.
 *
 * Replaces `method_exists` reflection in
 * {@see \Siren\Core\Service\Interceptors\RegistryResponseInterceptor}:
 * the interceptor checks `instanceof HasProvidedWalkerCapabilities`
 * rather than dispatching on method presence.
 */
interface HasProvidedWalkerCapabilities
{
    /**
     * @return string[] Capability ids the implementer's walker
     *                  iteration produces. Empty list means "no
     *                  walker capabilities advertised" — calcs that
     *                  require any capability won't be offered.
     */
    public function getProvidedWalkerCapabilities(): array;
}
