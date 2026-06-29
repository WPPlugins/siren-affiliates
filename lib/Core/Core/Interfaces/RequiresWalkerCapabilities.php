<?php

namespace Siren\Core\Core\Interfaces;

/**
 * Marker for registry items that depend on a structured walker (cascade,
 * weighted, geographic, etc.) and need the yielded walker steps to
 * provide particular capabilities. Sibling of
 * {@see HasProvidedWalkerCapabilities} — the consumer-side marker,
 * where that interface is the producer-side. The program-edit calc
 * picker filters strategies whose required capabilities aren't a
 * subset of the bound collaborator group's provided walker capabilities.
 *
 * Capability ids are opaque strings here so this interface stays in
 * Core. The actual vocabulary lives in the tier that owns the
 * capabilities (e.g. Pro's `WalkerCapability` enum). PHP's
 * `instanceof` against this interface is what
 * {@see \Siren\Core\Service\Interceptors\RegistryResponseInterceptor}
 * uses to surface the field in registry responses.
 */
interface RequiresWalkerCapabilities
{
    /**
     * Capability ids the walker step yielded to this item must
     * implement. Empty array means "no walker required" (the item
     * works against any structure).
     *
     * @return string[]
     */
    public function getRequiredWalkerCapabilities(): array;
}
