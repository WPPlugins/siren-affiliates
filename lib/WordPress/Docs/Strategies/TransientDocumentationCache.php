<?php

namespace Siren\WordPress\Docs\Strategies;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Docs\Core\Interfaces\DocumentationCache;

/**
 * Keeps documentation in WordPress transients.
 *
 * Transients survive across requests on any WordPress site. The object cache
 * only does when a persistent cache plugin (Redis, Memcached) is installed,
 * and documentation is fetched over the network, so it is worth keeping.
 */
class TransientDocumentationCache implements DocumentationCache
{
    protected string $prefix;

    public function __construct(string $prefix = 'siren_docs_')
    {
        $this->prefix = $prefix;
    }

    /**
     * @inheritDoc
     */
    public function get(string $key): mixed
    {
        $value = get_transient($this->prefix . $key);

        if ($value === false) {
            throw new CachedItemNotFoundException(\esc_html('Cached item ' . $key . ' was not found'));
        }

        return $value;
    }

    /**
     * @inheritDoc
     */
    public function set(string $key, $value, ?int $ttl): void
    {
        set_transient($this->prefix . $key, $value, $ttl ?? 0);
    }

    /**
     * @inheritDoc
     */
    public function delete(string $key): void
    {
        delete_transient($this->prefix . $key);
    }

    /**
     * @inheritDoc
     */
    public function exists(string $key): bool
    {
        return get_transient($this->prefix . $key) !== false;
    }

    /**
     * @inheritDoc
     */
    public function clear(): void
    {
        global $wpdb;

        // Delete all transients with our prefix
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                '_transient_' . $this->prefix . '%',
                '_transient_timeout_' . $this->prefix . '%'
            )
        );
    }
}
