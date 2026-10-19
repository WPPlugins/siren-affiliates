<?php

namespace Siren\Core\Packages\Enums;

/**
 * Where in a boot a package's initializers load.
 *
 * Container bindings are last-write-wins and listeners run in the order they
 * attach, so the load order is behavior. A split domain's packages load in
 * the slots its single Core and Service initializers used to hold, which
 * keeps every build's order as it was.
 */
enum PackageSlot: string
{
    /** With the other domains' Core initializers. */
    case Core = 'core';

    /** With the other domains' Service initializers. */
    case Service = 'service';

    /**
     * With the platform's own initializers, where the platform's integration
     * loader lists the domain's platform layer.
     */
    case Platform = 'platform';

    /**
     * Last, after the platform overrides, so a binding made here replaces
     * the database storage on a site that reads its records from Siren
     * Cloud.
     */
    case Cloud = 'cloud';

    /** When the plugin activates or Cloud installs its schema. */
    case Install = 'install';
}
