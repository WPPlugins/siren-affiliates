<?php

namespace Siren\WordPress\Extensions\EDD\Services;

use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

/**
 * Class AdminEnqueueService
 *
 * Handles the enqueueing of admin styles and scripts for the EDD integration.
 */
class AdminEnqueueService
{
    use ProvidesPluginAssetVersion;

    public function __construct(
        protected CanResolveUrls $urlResolver,
        protected CollaboratorSelect2EnqueueService $collaboratorSelect2
    ) {
    }

    /**
     * Enqueues admin-specific styles and scripts for the EDD integration.
     *
     * Loads EDD's bundled select2 library (EDD does not load WP's bundled
     * select2 on its admin screens), then delegates the collaborator dropdown
     * to the shared enqueue service with the bundled library as a dependency.
     *
     * @return void
     */
    public function enqueueAdminScripts()
    {
        wp_enqueue_style(
            'siren-select2-css',
            $this->urlResolver->getUrl('wordpress-core::public/css/select2.css'),
            [],
            $this->getPluginAssetVersion()
        );

        wp_enqueue_script(
            'siren-select2-js',
            $this->urlResolver->getUrl('wordpress-core::public/js/select2.min.js'),
            ['jquery'],
            $this->getPluginAssetVersion(),
            true
        );

        $this->collaboratorSelect2->enqueue(['siren-select2-js']);
    }
}
