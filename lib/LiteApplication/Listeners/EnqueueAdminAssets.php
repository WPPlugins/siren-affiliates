<?php

namespace Siren\LiteApplication\Listeners;

use Siren\Vendor\PHPNomad\Core\Facades\InstanceProvider;
use Siren\Vendor\PHPNomad\Core\Facades\PathResolver;
use Siren\Vendor\PHPNomad\Core\Facades\Template;
use Siren\Vendor\PHPNomad\Core\Facades\UrlResolver;
use Siren\Vendor\PHPNomad\Template\Interfaces\ScreenResolverStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

class EnqueueAdminAssets
{
    use ProvidesPluginAssetVersion;

    public function enqueue(): void
    {
        // Default CSS that we want to load on every page.
        wp_enqueue_style('siren-admin-menu', UrlResolver::getUrl('wpl::public/assets/siren-admin-menu.css'), [], $this->getPluginAssetVersion());
    }

    public function renderFooter($text)
    {
        $screen = InstanceProvider::get(ScreenResolverStrategy::class);

        if (Str::startsWith((string)$screen->getCurrentScreen(), 'siren')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wpl::public/templates/admin/components/footer.php emits a static "Siren Affiliates" span with no dynamic values.
            return Template::render(PathResolver::getPath('wpl::public/templates/admin/components/footer'));
        }

        return $text;
    }
}
