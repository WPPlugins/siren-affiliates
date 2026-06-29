<?php

namespace Siren\WordPress\Extensions\Core;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Interfaces\Extension;

/**
 * Core WordPress extension that provides fundamental WordPress features.
 *
 * This extension is always active when running in WordPress and declares
 * support for basic WordPress features like Posts that other modules can
 * depend on.
 */
class Integration implements Extension, HasLoadCondition, Loadable
{
    protected bool $isActive = false;

    public function getName(): string
    {
        return 'WordPress Core';
    }

    public function getDescription(): string
    {
        return 'Provides core WordPress features like Posts support';
    }

    public function shouldLoad(): bool
    {
        return $this->canActivate();
    }

    public function canActivate(): bool
    {
        // Always available in WordPress
        return function_exists('add_action');
    }

    public function load(): void
    {
        $this->isActive = true;
    }

    public function getSupports(): array
    {
        return [
            Features::Posts,
        ];
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    public static function getId(): string
    {
        return 'wordpress-core';
    }

    public function getRootPath(): string
    {
        return __FILE__;
    }
}
