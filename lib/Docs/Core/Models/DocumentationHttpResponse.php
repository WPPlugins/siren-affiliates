<?php

namespace Siren\Docs\Core\Models;

/**
 * Immutable documentation HTTP response value object.
 */
final class DocumentationHttpResponse
{
    /**
     * @param int $status
     * @param string $body
     */
    public function __construct(
        private readonly int $status,
        private readonly string $body
    ) {
    }

    /**
     * Returns the HTTP status code.
     *
     * @return int
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * Returns the raw response body.
     *
     * @return string
     */
    public function getBody(): string
    {
        return $this->body;
    }
}
