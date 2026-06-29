<?php

namespace Siren\LiteApplication\Models;

use Siren\Module\Core\Interfaces\Module;

class LiteModule implements Module
{
    public static function getId(): string
    {
        return 'wpl';
    }

    public function getRootPath(): string
    {
        return SIREN_LITE_WORDPRESS_APPLICATION_ROOT;
    }
}