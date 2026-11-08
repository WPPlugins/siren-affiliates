<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Strategies;

use Siren\Vendor\PHPNomad\Cache\Enums\Operation;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CachePolicy;

class DefaultCachePolicy implements CachePolicy
{
    public function shouldCache(string $operation, array $context = []): bool
    {
        return true;
    }

    public function getCacheKey(array $context): string
    {
        return md5(serialize($context));
    }

    public function getTtl(array $context = []): ?int
    {
        return 3600;
    }

    public function shouldInvalidate(string $operation, array $context = []): bool
    {
        return Operation::isInvalidatingOperation($operation);
    }
}
