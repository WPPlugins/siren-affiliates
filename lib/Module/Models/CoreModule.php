<?php

namespace Siren\Module\Models;

use Siren\Module\Core\Interfaces\Module;

/**
 * Core module for path resolution.
 *
 * Registers the 'core' module identifier for use in template paths
 * like core::public/components/column
 */
class CoreModule implements Module
{
    /**
     * Returns the module identifier 'core'.
     *
     * @return string
     */
    public static function getId(): string
    {
        return 'core';
    }

    /**
     * Returns the root path of the siren-core package.
     *
     * @return string
     */
    public function getRootPath(): string
    {
        // Points to siren-core root (2 levels up from lib/Module/Models)
        return dirname(__DIR__, 2);
    }
}
