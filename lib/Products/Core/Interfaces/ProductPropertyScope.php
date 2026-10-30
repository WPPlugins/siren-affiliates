<?php

namespace Siren\Products\Core\Interfaces;

/**
 * Which stores the current request may see products of, and which store it
 * speaks for.
 *
 * Siren Cloud answers from the request's Property context: a member limited
 * to some Properties, and a connected site's token pinned to one. A
 * WordPress install has no Property context, so everything is visible and
 * nothing is pinned.
 */
interface ProductPropertyScope
{
    /**
     * The Properties the request may see, or null for every one.
     *
     * @return list<int>|null
     */
    public function accessiblePropertyIds(): ?array;

    /**
     * The Property the request writes for, such as a connected site's, or
     * null when it isn't pinned to one.
     */
    public function writePropertyId(): ?int;
}
