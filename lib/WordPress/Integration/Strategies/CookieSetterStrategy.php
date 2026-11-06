<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Opportunities\Core\Interfaces\CookieSetterStrategy as CookieSetterStrategyInterface;

class CookieSetterStrategy implements CookieSetterStrategyInterface
{
    protected array $cookies = [];

    /**
     * @inheritDoc
     */
    public function setCookie(string $name, string $value = '', array $options = []): void
    {
        $serverCookieWasQueued = false;

        // Via a WordPress filter we allow disabling the server side cookie set. Check that here.
        $useJavaScriptCookies = apply_filters('siren_force_javascript_opportunity_cookies', true);

        // An AJAX or REST response prints no page, so the JavaScript fallback
        // never runs there. A shopper's first opportunity can be opened by a
        // coupon or checkout request, through admin-ajax, wc-ajax or the
        // Store API of the block cart and checkout, so it is set in the
        // response header. Once output has started, a header would only
        // raise a warning inside the response, so the fallback is queued.
        if ((!$useJavaScriptCookies || $this->rendersNoPage()) && !headers_sent()) {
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

    /**
     * Whether this request answers with data rather than a page.
     */
    protected function rendersNoPage(): bool
    {
        if (wp_doing_ajax()) {
            return true;
        }

        if (function_exists('wp_is_serving_rest_request')) {
            return wp_is_serving_rest_request();
        }

        return defined('REST_REQUEST') && REST_REQUEST;
    }

    public function getCookies(): array
    {
        return $this->cookies;
    }
}
