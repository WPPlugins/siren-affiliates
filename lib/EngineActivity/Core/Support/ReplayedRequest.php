<?php

namespace Siren\EngineActivity\Core\Support;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\EngineActivity\Core\Models\PausedIngest;

/**
 * A queued request, rebuilt for its replay.
 *
 * Holds the params, headers, and raw body the endpoint accepted, so the
 * replay reads them exactly as the endpoint would have. A webhook source
 * reads the raw body and its own headers (Shopify names the event in one),
 * and the event factories read params.
 *
 * @see PausedIngest::getRequest()
 */
final class ReplayedRequest implements Request
{
    /** @var array<string, mixed> */
    private array $params;

    /** @var array<string, string> */
    private array $headers = [];

    private string $body;

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $headers
     * @param string $body
     */
    public function __construct(array $params, array $headers = [], string $body = '')
    {
        $this->params = $params;
        $this->body = $body;

        foreach ($headers as $name => $value) {
            if (is_scalar($value)) {
                $this->headers[strtolower((string) $name)] = (string) $value;
            }
        }
    }

    /**
     * Rebuilds the request a paused event stored.
     */
    public static function fromPausedEvent(PausedIngest $event): self
    {
        $stored = $event->getRequest();

        return new self($stored['params'], $stored['headers'], $stored['body']);
    }

    /** @inheritDoc */
    public function getHeader(string $name)
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** @inheritDoc */
    public function setHeader(string $name, $value): void
    {
        $this->headers[strtolower($name)] = (string) $value;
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
        return $this->body;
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
