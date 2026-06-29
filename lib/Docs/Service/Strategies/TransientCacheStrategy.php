<?php

namespace Siren\Docs\Service\Strategies;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;

/**
 * WordPress transient-based cache strategy.
 *
 * Uses WordPress transients for persistent caching that survives across requests.
 * This is preferred over ObjectCacheStrategy when persistent caching is required
 * and a persistent object cache plugin (Redis, Memcached) may not be available.
 */
class TransientCacheStrategy implements CacheStrategy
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
