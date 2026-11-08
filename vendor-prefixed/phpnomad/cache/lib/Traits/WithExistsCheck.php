<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Cache\Traits;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;

trait WithExistsCheck
{
    /**
     * Returns true if the specified cache item exists.
     *
     * @param string $key
     * @return bool
     */
    public function exists(string $key): bool
    {
        try {
            $this->get($key);
            return true;
        } catch (CachedItemNotFoundException $e) {
            return false;
        }
    }
}