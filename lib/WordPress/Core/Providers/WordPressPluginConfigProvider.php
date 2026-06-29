<?php

namespace Siren\WordPress\Core\Providers;

use Siren\Vendor\PHPNomad\Auth\Interfaces\PlatformContextProvider;
use Siren\Vendor\PHPNomad\Cache\Interfaces\HasCacheKeyPrefix;
use Siren\Vendor\PHPNomad\Cache\Interfaces\HasDefaultTtl;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasRestNamespace;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Vendor\PHPNomad\Translations\Interfaces\HasTextDomain;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\WordPress\Core\Strategies\Initializer;

class WordPressPluginConfigProvider implements PlatformContextProvider, HasCacheKeyPrefix, HasDefaultTtl, HasLocalDatabasePrefix, HasRestNamespace, HasTextDomain
{
    protected const PLUGIN_NAME = 'siren';

    /**
     * Gets the WordPress text domain for translations.
     *
     * @return string
     */
    public function getTextDomain(): string
    {
        return static::PLUGIN_NAME;
    }

    /** @inheritDoc */
    public function getRestNamespace(): string
    {
        return static::PLUGIN_NAME . '/v1';
    }

    public function getCacheKeyPrefix(): string
    {
        return static::PLUGIN_NAME;
    }

    public function getDefaultTtl(): ?int
    {
        return DAY_IN_SECONDS;
    }

    /** @inheritDoc */
    public function getLocalDatabasePrefix(): string
    {
        return static::PLUGIN_NAME;
    }

    public function getAdminUrl(): string
    {
        return admin_url();
    }

    public function getPlatformName(): string
    {
        return 'WordPress';
    }

    public function getPlatformLogoSrc(): string
    {
        return admin_url('images/wordpress-logo.svg');
    }

    public function getAdminLogoSrc(): ?string
    {
        if(!has_custom_logo()){
            return null;
        }

        $logoSetting = get_theme_mod( 'custom_logo' );
        $logo = wp_get_attachment_image_src( $logoSetting , 'full' );

        return esc_url(Arr::first($logo));
    }


    /**
     * Returns the WordPress home URL for the site.
     *
     * @return string
     */
    public function getSiteUrl(): string
    {
        return get_home_url();
    }
}