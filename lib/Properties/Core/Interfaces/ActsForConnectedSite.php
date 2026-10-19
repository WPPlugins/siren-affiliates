<?php

namespace Siren\Properties\Core\Interfaces;

/**
 * A caller that acts for one connected site: a WordPress site's OAuth token
 * on a record route. Lets platform-neutral code tell a site's request apart
 * from a person's without knowing how Cloud authenticates it.
 */
interface ActsForConnectedSite
{
    /**
     * The site's Property, or null when it could not be resolved.
     */
    public function getPropertyId(): ?int;
}
