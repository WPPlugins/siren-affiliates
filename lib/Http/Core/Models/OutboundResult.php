<?php

namespace Siren\Http\Core\Models;

/**
 * The outcome of one outbound request to a customer URL.
 *
 * Only a short excerpt of the response is kept. The body of a customer's
 * endpoint is theirs, and keeping more of it would turn a delivery log into a
 * way to read whatever a URL returns.
 */
final class OutboundResult
{
    public function __construct(
        private readonly ?int $statusCode,
        private readonly string $excerpt,
        private readonly ?string $error,
        private readonly int $durationMs
    ) {
    }

    /** The HTTP status, or null when no response arrived. */
    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    /** A short, printable excerpt of the response body. */
    public function getExcerpt(): string
    {
        return $this->excerpt;
    }

    /** The transport error, or null when a response arrived. */
    public function getError(): ?string
    {
        return $this->error;
    }

    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    public function isSuccess(): bool
    {
        return $this->error === null && $this->statusCode !== null && $this->statusCode >= 200 && $this->statusCode < 300;
    }
}
