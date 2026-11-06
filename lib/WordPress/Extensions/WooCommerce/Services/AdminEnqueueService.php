<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService;

class AdminEnqueueService
{
    public function __construct(
        protected CanResolveUrls $urlResolver,
        protected CollaboratorSelect2EnqueueService $collaboratorSelect2
    ) {
    }

    /**
     * Enqueues admin scripts and styles for the WooCommerce integration.
     *
     * Delegates the collaborator dropdown to the shared enqueue service, then
     * applies WooCommerce-specific tab styling for the Siren collaborator panel.
     *
     * @return void
     */
    public function enqueueAdminScripts()
    {
        $this->collaboratorSelect2->enqueue();

        $svg = $this->urlResolver->getUrl('wpl::public/assets/icon.svg');

        wp_register_style('siren_collaborator_data_tab_styles', $this->urlResolver->getUrl('wc::public/siren-wc-admin-styles.css'), array(), '1.0.0');
        wp_add_inline_style('siren_collaborator_data_tab_styles', "
            .siren_collaborator_data_tab a:before {
                    background-image: url('" . esc_url($svg) . "')!important;
                }
            ");
        wp_enqueue_style('siren_collaborator_data_tab_styles');
    }
}
