<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Cache;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;
use Siren\Vendor\PHPNomad\Cache\Traits\WithExistsCheck;

class ObjectCacheStrategy implements CacheStrategy
{
    use WithExistsCheck;

    /** @inheritDoc */
    public function get(string $key)
    {
        $found = false;
        $cache = wp_cache_get($key, '', false, $found);

        if (!$found) {
            throw new CachedItemNotFoundException(\esc_html('Cached item ' . $key . ' Was not found'));
        }

        return $cache;
    }

    /** @inheritDoc */
    public function set(string $key, $value, ?int $ttl): void
    {
        wp_cache_set($key, $value, '', $ttl);
    }

    /** @inheritDoc */
    public function delete(string $key): void
    {
        wp_cache_delete($key);
    }

    /** @inheritDoc */
    public function clear(): void
    {
        wp_cache_flush();
    }
}