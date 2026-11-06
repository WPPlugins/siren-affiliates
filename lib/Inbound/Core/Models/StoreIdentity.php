<?php

namespace Siren\Inbound\Core\Models;

/**
 * How Siren learns which store a platform connection belongs to.
 *
 * Part of an integration recipe ({@see SourceDefinition::withStoreIdentity()}).
 * A store has a handle, the platform's own short name for it, such as
 * `example` for the Shopify store at `example.myshopify.com`. Siren reads it
 * three ways, each optional:
 *
 * - From the store's address, when the host ends with the platform's own
 *   domain ({@see self::$hostSuffix}).
 * - From the store's home page, which prints it in a pattern the platform
 *   always uses ({@see self::$pagePattern}). That covers a store on its own
 *   domain.
 * - From each webhook delivery, which names the store in a header
 *   ({@see self::$senderHeader}).
 *
 * A home page whose final address matches {@see self::$passwordPathPattern}
 * is a store that only lets in visitors with a password.
 *
 * Handles are kept to lowercase letters, digits and hyphens, so a value read
 * from a page or a header can be put in a link without escaping.
 */
final class StoreIdentity
{
    /** The characters a handle may hold. */
    private const HANDLE = '/^[a-z0-9][a-z0-9-]{0,62}$/';

    /**
     * @param string|null $senderHeader The delivery header that names the sending store, such as `X-Shopify-Shop-Domain`.
     * @param string|null $hostSuffix The platform's own store domain, with its leading dot, such as `.myshopify.com`.
     * @param string|null $pagePattern A regular expression whose first group is the handle, matched against the home page.
     * @param string|null $passwordPathPattern A regular expression matched against the home page's final path, for a store behind a password.
     */
    public function __construct(
        public readonly ?string $senderHeader = null,
        public readonly ?string $hostSuffix = null,
        public readonly ?string $pagePattern = null,
        public readonly ?string $passwordPathPattern = null
    ) {
    }

    /**
     * The handle a host names, when it is on the platform's own domain.
     *
     * @param string $host A host name, such as `example.myshopify.com`.
     */
    public function handleFromHost(string $host): ?string
    {
        if ($this->hostSuffix === null) {
            return null;
        }

        $host = strtolower(trim($host));
        $suffix = strtolower($this->hostSuffix);

        if (strlen($host) <= strlen($suffix) || substr($host, -strlen($suffix)) !== $suffix) {
            return null;
        }

        return self::cleanHandle(substr($host, 0, -strlen($suffix)));
    }

    /**
     * The handle a store's home page prints, if it prints one.
     *
     * @param string $html The page.
     */
    public function handleFromPage(string $html): ?string
    {
        if ($this->pagePattern === null || $html === '') {
            return null;
        }

        if (@preg_match($this->pagePattern, $html, $match) !== 1 || !isset($match[1])) {
            return null;
        }

        return self::cleanHandle(strtolower($match[1]));
    }

    /**
     * Whether a page's final path says the store wants a password.
     *
     * @param string $path The path the page was served from, such as `/password`.
     */
    public function isPasswordPage(string $path): bool
    {
        return $this->passwordPathPattern !== null && @preg_match($this->passwordPathPattern, $path) === 1;
    }

    /**
     * A handle, or null when it holds anything a handle cannot.
     */
    public static function cleanHandle(string $handle): ?string
    {
        return preg_match(self::HANDLE, $handle) === 1 ? $handle : null;
    }
}
