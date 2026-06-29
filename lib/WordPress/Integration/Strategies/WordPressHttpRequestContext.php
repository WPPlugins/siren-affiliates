<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Http\Core\Interfaces\HttpRequestContext;

/**
 * WordPress implementation of HttpRequestContext.
 *
 * Reads PHP superglobals and applies WordPress sanitization conventions
 * (wp_unslash + sanitize_text_field) before returning values to callers.
 *
 * filter_input() is used for request reads so WordPress-specific request
 * handling stays out of the business layer and the implementation avoids
 * direct superglobal access.
 *
 * Security model: this is a read-only accessor with no side effects, used
 * for unauthenticated, public-by-design reads — referral tracking
 * parameters on inbound visits (?ref=) and signature-verified action
 * tokens (the JWT itself proves the request origin). It is never used to
 * authorize or perform privileged state changes; admin mutations read
 * input at their own boundary behind wp_verify_nonce() and
 * current_user_can() checks (see the extension Coupon/ProductAdminService
 * handleSave() methods). Nonces are not applicable to public tracking
 * links, which arrive from off-site with no WordPress session.
 */
class WordPressHttpRequestContext implements HttpRequestContext
{
    public function getQueryParam(string $name): ?string
    {
        $value = filter_input(INPUT_GET, $name, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        return $this->sanitize($value);
    }

    public function getBodyParam(string $name): ?string
    {
        $value = filter_input(INPUT_POST, $name, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        return $this->sanitize($value);
    }

    public function getParam(string $name): ?string
    {
        // Try POST first (typically the richer source for mutations), then GET.
        $value = $this->getBodyParam($name);
        return $value !== null ? $value : $this->getQueryParam($name);
    }

    public function getCookie(string $name): ?string
    {
        $value = filter_input(INPUT_COOKIE, $name, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        return $this->sanitize($value);
    }

    public function getHeader(string $name): ?string
    {
        $httpKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $rawKey = strtoupper(str_replace('-', '_', $name));

        foreach ([$httpKey, $rawKey] as $key) {
            $value = filter_input(INPUT_SERVER, $key, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $sanitized = $this->sanitize($value);
            if ($sanitized !== null) {
                return $sanitized;
            }
        }

        return null;
    }

    public function getClientIp(): ?string
    {
        $value = filter_input(INPUT_SERVER, 'REMOTE_ADDR', FILTER_VALIDATE_IP);
        $sanitized = $this->sanitize($value);
        if ($sanitized === null) {
            return null;
        }
        return filter_var($sanitized, FILTER_VALIDATE_IP) ?: null;
    }

    public function getRequestUri(): ?string
    {
        $value = filter_input(INPUT_SERVER, 'REQUEST_URI', FILTER_SANITIZE_URL);
        return $this->sanitize($value);
    }

    /**
     * @param mixed $value
     */
    protected function sanitize($value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value)) {
            $value = (string) $value;
        }

        return sanitize_text_field(wp_unslash($value));
    }
}
