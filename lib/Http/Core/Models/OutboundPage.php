<?php

namespace Siren\Http\Core\Models;

/**
 * A page read from a customer's URL, after any redirects.
 *
 * The body is only the first part of the page, up to the reader's cap.
 */
final class OutboundPage
{
    /**
     * @param int|null $statusCode
     * @param string $finalUrl
     * @param string $body
     * @param string|null $error
     * @param array<string, string> $headers The final response's headers, by lowercase name.
     */
    public function __construct(
        private readonly ?int $statusCode,
        private readonly string $finalUrl,
        private readonly string $body,
        private readonly ?string $error = null,
        private readonly array $headers = []
    ) {
    }

    /** The final response's status, or null when none arrived. */
    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /** The URL the page was served from, after redirects. */
    public function getFinalUrl(): string
    {
        return $this->finalUrl;
    }

    /** The first part of the page. */
    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * A header of the final response, such as `Content-Security-Policy`, or null.
     *
     * Names ignore case. A header sent more than once is joined with commas.
     */
    public function getHeader(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** Why the page could not be read, or null. */
    public function getError(): ?string
    {
        return $this->error;
    }
}
