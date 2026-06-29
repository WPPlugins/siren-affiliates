<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;
use Siren\Module\Core\Services\ModuleProviderService;

class InheritedPathResolver implements CanResolvePaths, CanResolveUrls
{
    public function __construct(protected ModuleProviderService $moduleProviderService)
    {

    }

    /**
     * @param string $assetName
     * @return string
     */
    protected function getRootPath(string $assetName): string
    {
        $module = Str::before($assetName, '::');

        return $this->moduleProviderService->getModule($module)?->getRootPath() ?? '';
    }

    /**
     * Resolves the filesystem path for a module asset.
     *
     * Takes an asset name in the format "module::path" and resolves it to a full
     * filesystem path. The module portion (before "::") is used to locate the module's
     * root path, which is then combined with the asset path (after "::") to produce
     * the full path using WordPress plugin directory conventions.
     *
     * @param string $assetName Optional asset name in "module::path" format. If empty or
     *                          if the module cannot be resolved, an empty string is returned.
     * @return string The full filesystem path to the asset, or an empty string if the
     *                module root path cannot be resolved.
     */
    public function getPath(string $assetName = ''): string
    {
        $rootPath = $this->getRootPath($assetName);

        if(!$rootPath){
            return '';
        }
        return plugin_dir_path(trailingslashit($rootPath)) . Str::after($assetName, '::');
    }

    /**
     * Resolves the URL for a module asset.
     *
     * Takes an asset name in the format "module::path" and resolves it to a full URL. The module portion (before "::") is used to locate the module's root path, which is then combined with the asset path (after "::") to produce the full URL using WordPress plugin directory URL conventions.
     *
     * @param string $assetName The asset name in "module::path" format.
     * @return string The full URL to the asset, or an empty string if the module root path cannot be resolved.
     */
    public function getUrl(string $assetName): string
    {
        $rootPath = $this->getRootPath($assetName);

        if(!$rootPath){
            return '';
        }
        return plugin_dir_url(trailingslashit($rootPath)) . Str::after($assetName, '::');
    }

}