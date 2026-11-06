<?php

namespace Siren\Reporting\Core\Interfaces;

/**
 * The connections the health scan watches on this platform, and the probes
 * it runs on the idle ones.
 *
 * None by default, since a WordPress site is its own store and has no
 * connections to watch ({@see \Siren\Reporting\Core\Services\NoConnectionHealthProbes}).
 * Siren Cloud binds its own.
 */
interface ConnectionHealthProbes
{
    /**
     * @return list<ConnectionSource>
     */
    public function sources(): array;

    /**
     * @return list<ConnectionProbe>
     */
    public function probes(): array;
}
