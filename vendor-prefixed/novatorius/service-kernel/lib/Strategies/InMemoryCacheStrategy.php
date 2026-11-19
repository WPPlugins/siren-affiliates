<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Strategies;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;

class InMemoryCacheStrategy implements CacheStrategy
{
    protected array $cache = [];
    protected array $expiry = [];

    public function get(string $key)
    {
        if (!$this->exists($key)) {
            throw new CachedItemNotFoundException(\esc_html("Cache key '$key' not found"));
        }

        return $this->cache[$key];
    }

    public function set(string $key, $value, ?int $ttl): void
    {
        $this->cache[$key] = $value;

        if ($ttl !== null) {
            $this->expiry[$key] = time() + $ttl;
        } else {
            unset($this->expiry[$key]);
        }
    }

    public function delete(string $key): void
    {
        unset($this->cache[$key], $this->expiry[$key]);
    }

    public function exists(string $key): bool
    {
        if (!array_key_exists($key, $this->cache)) {
            return false;
        }

        if (isset($this->expiry[$key]) && time() > $this->expiry[$key]) {
            $this->delete($key);
            return false;
        }

        return true;
    }

    public function clear(): void
    {
        $this->cache = [];
        $this->expiry = [];
    }
}
