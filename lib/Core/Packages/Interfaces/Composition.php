<?php

namespace Siren\Core\Packages\Interfaces;

/**
 * A build's choice of packages.
 *
 * Each build has one composition root that implements this, and it is the
 * only place that decides which packages the build contains: Lite,
 * Essentials, Plus and Pro each in their own application folder, and Siren
 * Cloud in saas/. The shared loaders take the composition and load what it
 * lists, so they no longer decide a build's contents for a split domain.
 */
interface Composition
{
    /**
     * The packages the build loads. Within a domain and slot, they load in
     * this order.
     *
     * @return list<Package>
     */
    public function getPackages(): array;
}
