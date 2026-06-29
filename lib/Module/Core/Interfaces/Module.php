<?php

namespace Siren\Module\Core\Interfaces;

interface Module
{
    /**
     * Returns the unique identifier of the module.
     *
     * Used to identify the module in the registry, but also for template paths.
     * Example, rendering the template `wc::module/module` will look for the file `module/module.php` in the module's root path'.
     *
     * @return string
     */
    public static function getId(): string;

    /**
     * Returns the root path of the module.
     *
     * Used to locate the module's templates and other resources.'
     *
     * @return string
     */
    public function getRootPath(): string;
}