<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

class AdminEnqueueService
{
    use ProvidesPluginAssetVersion;

    public function __construct(
        protected CanResolveUrls $urlResolver,
        protected CollaboratorSelect2EnqueueService $collaboratorSelect2
    ) {
    }

    /**
     * Enqueues admin scripts and styles for the NorthCommerce integration.
     *
     * Loads NorthCommerce's bundled select2 library, then delegates the
     * collaborator dropdown to the shared enqueue service with the bundled
     * library as a dependency.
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
