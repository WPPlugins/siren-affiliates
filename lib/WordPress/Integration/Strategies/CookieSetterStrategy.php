<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Vendor\PHPNomad\Core\Facades\UrlResolver;
use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy as CookieSetterStrategyInterface;

class CookieSetterStrategy implements CookieSetterStrategyInterface
{
    protected UrlResolver $urlResolver;
    protected array $cookies = [];

    public function __construct(UrlResolver $urlResolver)
    {
        $this->urlResolver = $urlResolver;
    }

    /**
     * @inheritDoc
     */
    public function setCookie(string $name, string $value = '', array $options = []): void
    {
        $serverCookieWasQueued = false;

        // Via a WordPress filter we allow disabling the server side cookie set. Check that here.
        $useJavaScriptCookies = apply_filters('siren_force_javascript_opportunity_cookies', true);

        if (!$useJavaScriptCookies) {
            // If we are allowed to use a server side set, do it now. setcookie()
            // returns false when PHP cannot queue the header, which is the only
            // case where we need the JavaScript fallback.
            $serverCookieWasQueued = setcookie($name, $value, $options);
        }

        // If something went wrong when setting the cookie, queue it up with fallback JS method.
        if (!$serverCookieWasQueued) {
            $this->cookies[$name] = ['value' => $value, 'options' => $options];
        }
    }

    public function getCookies(): array
    {
        return $this->cookies;
    }
}
