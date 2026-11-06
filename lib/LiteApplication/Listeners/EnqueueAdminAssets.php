<?php

namespace Siren\LiteApplication\Listeners;

use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Vendor\PHPNomad\Template\Interfaces\ScreenResolverStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

class EnqueueAdminAssets
{
    use ProvidesPluginAssetVersion;

    public function __construct(
        protected CanResolveUrls $urls,
        protected CanResolvePaths $paths,
        protected CanRender $templates,
        protected ScreenResolverStrategy $screen
    ) {
    }

    public function enqueue(): void
    {
        // Default CSS that we want to load on every page.
        wp_enqueue_style('siren-admin-menu', $this->urls->getUrl('wpl::public/assets/siren-admin-menu.css'), [], $this->getPluginAssetVersion());
    }

    public function renderFooter($text)
    {
        if (Str::startsWith((string)$this->screen->getCurrentScreen(), 'siren')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wpl::public/templates/admin/components/footer.php emits a static "Siren Affiliates" span with no dynamic values.
            return $this->templates->render($this->paths->getPath('wpl::public/templates/admin/components/footer'));
        }

        return $text;
    }
}
