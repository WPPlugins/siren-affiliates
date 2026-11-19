<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Cache\Interfaces;

interface HasDefaultTtl
{
    /**
     * Returns the default cache TTL
     *
     * @return int
     */
    public function getDefaultTtl(): ?int;
}