<?php

namespace Siren\WordPress\Extensions\Core\Services;

use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

/**
 * Registers and enqueues the shared collaborator search dropdown.
 *
 * One copy of `select2-collaborator.js` lives at
 * `lib/WordPress/Extensions/Core/public/select2-collaborator.js` and every
 * integration that exposes a "Choose a Collaborator" dropdown (WooCommerce,
 * EDD, LifterLMS, NorthCommerce, etc.) delegates here instead of shipping
 * its own copy.
 */
class CollaboratorSelect2EnqueueService
{
    use ProvidesPluginAssetVersion;

    public const HANDLE = 'siren-select2-collaborator';

    public function __construct(protected CanResolveUrls $urlResolver)
    {
    }

    /**
     * Registers, localizes, and enqueues the collaborator dropdown script.
     *
     * Pass any integration-specific script dependencies (e.g. a bundled
     * select2 library) via `$extraDependencies`; jQuery is always added.
     *
     * @param string[] $extraDependencies Additional script handles to depend on.
     * @return void
     */
    public function enqueue(array $extraDependencies = []): void
    {
        wp_register_script(
            self::HANDLE,
            $this->urlResolver->getUrl('wordpress-core::public/select2-collaborator.js'),
            array_merge(['jquery'], $extraDependencies),
            $this->getPluginAssetVersion(),
            true
        );

        wp_localize_script(self::HANDLE, 'sirenAffiliatesSelect2Collaborator', [
            'rest_url' => rest_url('siren/v1/collaborators'),
            'rest_nonce' => wp_create_nonce('wp_rest'),
        ]);

        wp_enqueue_script(self::HANDLE);
    }
}
