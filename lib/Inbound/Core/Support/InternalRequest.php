<?php

namespace Siren\Inbound\Core\Support;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

/**
 * A request Siren builds for itself, holding only the params it was given.
 *
 * The visit factory reads its input from a request. When Siren records a
 * visit on the shopper's behalf, from a referral link on a paid order's
 * landing page, there is no visitor request to hand it, and the webhook's own
 * request must not be borrowed: its params are the platform's payload. This
 * carries just the fields the visit needs and nothing a caller supplied.
 *
 * @see \Siren\Inbound\Service\Services\StorefrontVisitRecorder
 */
final class InternalRequest implements Request
{
    /** @var array<string, mixed> */
    private array $params;

    /** @var array<string, mixed> */
    private array $headers = [];

    /**
     * @param array<string, mixed> $params
     */
    public function __construct(array $params)
    {
        $this->params = $params;
    }

    /** @inheritDoc */
    public function getHeader(string $name)
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** @inheritDoc */
    public function setHeader(string $name, $value): void
    {
        $this->headers[strtolower($name)] = $value;
    }

    /** @inheritDoc */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /** @inheritDoc */
    public function getParam(string $name)
    {
        return $this->params[$name] ?? null;
    }

    /** @inheritDoc */
    public function hasParam(string $name): bool
    {
        return array_key_exists($name, $this->params);
    }

    /** @inheritDoc */
    public function setParam(string $name, $value): void
    {
        $this->params[$name] = $value;
    }

    /** @inheritDoc */
    public function removeParam(string $name): void
    {
        unset($this->params[$name]);
    }

    /** @inheritDoc */
    public function getBody(): string
    {
        return (string) json_encode($this->params);
    }

    /** @inheritDoc */
    public function getParams(): array
    {
        return $this->params;
    }

    /** @inheritDoc */
    public function getUser(): ?User
    {
        return null;
    }
}
