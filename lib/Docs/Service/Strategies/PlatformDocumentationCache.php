<?php

namespace Siren\Docs\Service\Strategies;

use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;
use Siren\Docs\Core\Interfaces\DocumentationCache;

/**
 * Keeps documentation in the cache the platform already has, under a prefix
 * of its own. This is the default. On the hosted app the platform cache is
 * Redis.
 */
class PlatformDocumentationCache implements DocumentationCache
{
    protected const PREFIX = 'siren_docs_';

    public function __construct(protected CacheStrategy $cache)
    {
    }

    protected function prefixed(string $key): string
    {
        return self::PREFIX . $key;
    }

    /** @inheritDoc */
    public function get(string $key)
    {
        return $this->cache->get($this->prefixed($key));
    }

    /** @inheritDoc */
    public function set(string $key, $value, ?int $ttl): void
    {
        $this->cache->set($this->prefixed($key), $value, $ttl);
    }

    /** @inheritDoc */
    public function delete(string $key): void
    {
        $this->cache->delete($this->prefixed($key));
    }

    /** @inheritDoc */
    public function exists(string $key): bool
    {
        return $this->cache->exists($this->prefixed($key));
    }

    /**
     * Not supported: the platform cache holds far more than documentation,
     * and it has no way to clear one prefix. Entries expire on their own.
     *
     * @inheritDoc
     */
    public function clear(): void
    {
    }
}
