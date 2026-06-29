<?php

namespace Siren\Http\Core\Interfaces;

/**
 * Platform-agnostic access to the current HTTP request.
 *
 * This interface exists so business-layer code (Core/Service) can read query
 * parameters, cookies, headers, and other request metadata without touching
 * PHP superglobals directly. Superglobal access couples business logic to the
 * HTTP environment and makes tests brittle; an injected implementation keeps
 * the layers clean and lets tests supply arbitrary contexts.
 *
 * Implementations are responsible for applying appropriate sanitization for
 * their platform (e.g. wp_unslash + sanitize_text_field on WordPress).
 * Callers receive values that are safe to use in string comparisons and
 * datastore lookups but should still escape on output.
 */
interface HttpRequestContext
{
    /**
     * Returns a GET query-string parameter, or null if not present.
     */
    public function getQueryParam(string $name): ?string;

    /**
     * Returns a POST body parameter, or null if not present.
     */
    public function getBodyParam(string $name): ?string;

    /**
     * Returns a parameter from the combined request (query + body), or null if not present.
     */
    public function getParam(string $name): ?string;

    /**
     * Returns a cookie value, or null if not present.
     */
    public function getCookie(string $name): ?string;

    /**
     * Returns an HTTP header value by logical name (e.g. "X-Siren-Oid"), or null if not present.
     *
     * Implementations normalize the name as appropriate for the platform's
     * header-access convention. Either "X-Siren-Oid" or "HTTP_X_SIREN_OID"
     * should resolve to the same value.
     */
    public function getHeader(string $name): ?string;

    /**
     * Returns the remote client's IP address, or null if unavailable.
     *
     * The value is validated as an IP address before being returned.
     */
    public function getClientIp(): ?string;

    /**
     * Returns the current request URI path (e.g. "/foo/bar?x=1"), or null if unavailable.
     */
    public function getRequestUri(): ?string;
}
