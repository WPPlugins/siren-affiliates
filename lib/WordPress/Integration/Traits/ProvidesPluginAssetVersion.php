<?php

namespace Siren\WordPress\Integration\Traits;

trait ProvidesPluginAssetVersion
{
    /**
     * Cache-busting version for wp_enqueue_* / wp_register_* calls.
     *
     * The plugin entry point defines SIREN_PLUGIN_VERSION; the defined()
     * guard keeps the trait safe in test bootstraps where it isn't set.
     *
     * @return string|false
     */
    protected function getPluginAssetVersion()
    {
        return defined('SIREN_PLUGIN_VERSION') ? SIREN_PLUGIN_VERSION : false;
    }
}
