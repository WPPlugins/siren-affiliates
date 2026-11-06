<?php

namespace Siren\Inbound\Service\Services;

use Siren\Http\Core\Exceptions\UnsafeUrlException;
use Siren\Http\Core\Interfaces\OutboundPageReader;
use Siren\Inbound\Core\Models\StoreIdentity;

/**
 * Works out which store an address belongs to.
 *
 * The address alone answers for a store on the platform's own domain. For a
 * store on its own domain, Siren reads the home page once, from the server,
 * and looks for the handle the platform prints there. That read follows the
 * outbound rules ({@see OutboundPageReader}), so an address can never make
 * Siren reach inside the platform. The read also says when the store sits
 * behind a password page.
 *
 * Nothing here is stored. The handle builds links to the store's admin, and
 * the address is saved on the Property by the caller.
 */
class InboundStoreIdentityService
{
    public function __construct(protected ?OutboundPageReader $pages = null)
    {
    }

    /**
     * A store address cut down to its scheme and host, or null when it is not one.
     *
     * A bare host gets https. Paths, queries and fragments are dropped, since
     * a referral link is built on the home page.
     */
    public static function normalizeAddress(string $address): ?string
    {
        $address = trim($address);

        if ($address === '') {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $address) !== 1) {
            $address = 'https://' . $address;
        }

        $parts = parse_url($address);

        if (!is_array($parts) || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? 'https'));

        if ($scheme !== 'https' && $scheme !== 'http') {
            return null;
        }

        $host = strtolower(rtrim($parts['host'], '.'));

        if (preg_match('/^[a-z0-9]([a-z0-9-]{0,62}\.)*[a-z0-9-]{1,63}$/', $host) !== 1 || !str_contains($host, '.')) {
            return null;
        }

        return 'https://' . $host . (isset($parts['port']) && (int) $parts['port'] !== 443 ? ':' . (int) $parts['port'] : '');
    }

    /**
     * What Siren can tell about the store at an address.
     *
     * @param StoreIdentity $identity How the platform names its stores.
     * @param string $address A normalized address, from {@see self::normalizeAddress()}.
     * @return array{handle: string|null, passwordProtected: bool, checked: bool, problem: string|null}
     *   `checked` says whether the home page was read. `problem` says why it could not be.
     */
    public function identify(StoreIdentity $identity, string $address): array
    {
        $host = (string) parse_url($address, PHP_URL_HOST);
        $handle = $identity->handleFromHost($host);

        if ($this->pages === null || $identity->pagePattern === null) {
            return ['handle' => $handle, 'passwordProtected' => false, 'checked' => false, 'problem' => null];
        }

        try {
            $page = $this->pages->read($address);
        } catch (UnsafeUrlException $e) {
            return ['handle' => $handle, 'passwordProtected' => false, 'checked' => false, 'problem' => $e->getMessage()];
        }

        if ($page->getError() !== null) {
            return ['handle' => $handle, 'passwordProtected' => false, 'checked' => false, 'problem' => $page->getError()];
        }

        $finalHost = (string) parse_url($page->getFinalUrl(), PHP_URL_HOST);
        $finalPath = (string) (parse_url($page->getFinalUrl(), PHP_URL_PATH) ?? '/');

        $handle ??= $identity->handleFromPage($page->getBody()) ?? $identity->handleFromHost($finalHost);

        return [
            'handle' => $handle,
            'passwordProtected' => $identity->isPasswordPage($finalPath),
            'checked' => true,
            'problem' => null,
        ];
    }
}
