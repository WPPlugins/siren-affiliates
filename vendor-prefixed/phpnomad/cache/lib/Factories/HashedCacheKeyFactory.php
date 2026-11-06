<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */
namespace Siren\Vendor\PHPNomad\Cache\Factories;

use Siren\Vendor\PHPNomad\Cache\Interfaces\HasCacheKey;
use Siren\Vendor\PHPNomad\Cache\Interfaces\HasCacheKeyPrefix;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Str;

class HashedCacheKeyFactory implements HasCacheKey
{
    protected HasCacheKeyPrefix $cacheKeyPrefixProvider;
    protected LoggerStrategy $logger;

    public function __construct(HasCacheKeyPrefix $cacheKeyPrefixProvider, LoggerStrategy $logger)
    {
        $this->cacheKeyPrefixProvider = $cacheKeyPrefixProvider;
        $this->logger = $logger;
    }

    /**
     * Gets the cache key, using a hash
     *
     * @param array $context
     * @return string
     */
    public function getCacheKey(array $context): string
    {
        try {
            return $this->cacheKeyPrefixProvider->getCacheKeyPrefix() . '_' . Str::createHash($context);
        } catch (\ReflectionException $e) {
            $this->logger->logException($e);
            return '';
        }
    }
}
