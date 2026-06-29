<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\WordPress\Core\Events\ScriptsInit;
use Siren\WordPress\Integration\Traits\ProvidesPluginAssetVersion;

/**
 * @extends CanHandle<ScriptsInit>
 */
class EnqueueSubmitFormScripts implements CanHandle
{
    use ProvidesPluginAssetVersion;

    protected CanResolveUrls $urlResolver;

    public function __construct(CanResolveUrls $urlResolver)
    {
        $this->urlResolver = $urlResolver;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if(has_block('siren/collaborator-registration-form')){
            wp_register_script('siren-registration-form-handler', $this->urlResolver->getUrl('wpl::public/assets/siren-form.js'), [], $this->getPluginAssetVersion(), false);
            wp_localize_script('siren-registration-form-handler', 'sirenFormHandler', array(
                'root' => esc_url_raw(rest_url())
            ));

            wp_enqueue_script('siren-registration-form-handler');
        }
    }
}