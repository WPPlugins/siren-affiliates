<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Asset\Interfaces\AssetStrategy as AssetStrategyInterface;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;

class AssetStrategy implements AssetStrategyInterface
{
    /**
     * @inheritDoc
     */
    public function getUrlForRelativeAsset(string $file, string $relativeTo): string {
        $absolutePath = realpath(dirname($relativeTo) . DIRECTORY_SEPARATOR . $file);
        return $this->getUrlForAbsoluteAsset($absolutePath);
    }

    /**
     * @inheritDoc
     */
    public function getUrlForAbsoluteAsset(string $file): string
    {
        $path = $file;
        $file = basename($file);
        return plugin_dir_url($path) . $file;
    }
}