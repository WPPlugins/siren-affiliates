<?php

namespace Siren\Cache\Services;

use Siren\Vendor\PHPNomad\Cache\Events\CacheMissed;
use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Services\CacheableService;

/**
 * A cached read that treats an entry that vanished mid-read as a miss.
 *
 * The framework's cached read is two steps: ask whether the key exists, then
 * get it. An entry can go away between the two. Another request changed the
 * record and dropped it from the cache, it expired, or the cache server went
 * down after answering the first question. The get then throws, and because
 * nothing in the framework catches that, the request ended in a 500 for a
 * record that was sitting in the database the whole time.
 *
 * Every datastore reads through the one bound CacheableService, so fixing it
 * here covers every cached read on the platform: lookups by id, lookups by
 * compound key, and the table schema checks. A vanished entry is handled the
 * way a miss is. The value is loaded from its source, announced, and cached.
 *
 * @see \Siren\SaaS\Database\UnitOfWorkCacheableService The SaaS binding, which extends this.
 */
class MissTolerantCacheableService extends CacheableService
{
    /**
     * @param 'create'|'delete'|'read'|'update' $operation
     * @param array<mixed> $context
     * @return mixed
     */
    public function getWithCache(string $operation, array $context, callable $callback)
    {
        $key = $this->cachePolicy->getCacheKey($context);

        if ($this->cacheStrategy->exists($key) && $this->cachePolicy->shouldCache($operation, $context)) {
            try {
                // @phpstan-ignore phpnomad.cache.uncaughtException (the catch is the next line, and the rule flags every get outside a facade)
                return $this->cacheStrategy->get($key);
            } catch (CachedItemNotFoundException $e) {
                // Gone since exists() answered. Load it, as for any miss.
            }
        }

        $result = $callback();

        $this->eventStrategy->broadcast(new CacheMissed($operation, $context, $result));

        $this->cacheStrategy->set($key, $result, $this->cachePolicy->getTtl($context));

        return $result;
    }
}
