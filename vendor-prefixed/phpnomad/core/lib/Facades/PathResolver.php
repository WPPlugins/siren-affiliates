<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Core\Facades;

use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;

/**
 * @extends Facade<CanResolvePaths>
 */
class PathResolver extends Facade
{
    use WithInstance;

    public static function getPath(string $assetName): string
    {
        return static::instance()->getContainedInstance()->getPath($assetName);
    }

    protected function abstractInstance(): string
    {
        return CanResolvePaths::class;
    }
}