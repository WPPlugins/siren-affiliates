<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Http;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request as RequestInterface;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

final class Request implements RequestInterface
{
    protected array $headers = [];
    protected array $params = [];
    protected string $body;
    /** True when fromGlobals skipped buffering: getBody() lazily reads php://input. */
    protected bool $bodyDeferred = false;
    protected ?User $user = null;

    public function __construct(array $headers = [], array $params = [], string $body = '', ?User $user = null)
    {
        $this->headers = $headers;
        $this->params = $params;
        $this->body = $body;
        $this->user = $user;
    }

    public static function fromGlobals(): self
    {
        $headers = self::parseHeadersFromServer($_SERVER);
        $params = $_GET;

        // Only JSON bodies are buffered here (they feed params). Anything else
        // — media intake PUTs especially — can be arbitrarily large and is
        // streamed by its controller straight from php://input; buffering it
        // eagerly exhausts memory_limit before the controller ever runs.
        // getBody() still works for those requests via a lazy read.
        $contentType = $headers['content-type'] ?? '';
        $body = '';
        $deferred = true;
        if (str_contains($contentType, 'application/json')) {
            $body = file_get_contents('php://input') ?: '';
            $deferred = false;
            if ($body !== '') {
                $decoded = json_decode($body, true);
                if (is_array($decoded)) {
                    $params = array_merge($params, $decoded);
                }
            }
        }

        if (!empty($_POST)) {
            $params = array_merge($params, $_POST);
        }

        $request = new self($headers, $params, $body);
        $request->bodyDeferred = $deferred;

        return $request;
    }

    protected static function parseHeadersFromServer(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = $value;
            }
        }

        if (isset($server['CONTENT_TYPE'])) {
            $headers['content-type'] = $server['CONTENT_TYPE'];
        }

        if (isset($server['CONTENT_LENGTH'])) {
            $headers['content-length'] = $server['CONTENT_LENGTH'];
        }

        return $headers;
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
        return Arr::dot($this->params, $name);
    }

    /** @inheritDoc */
    public function hasParam(string $name): bool
    {
        return Arr::has($this->params, $name);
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
        if ($this->bodyDeferred && $this->body === '') {
            $this->body = file_get_contents('php://input') ?: '';
            $this->bodyDeferred = false;
        }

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
        return $this->user;
    }
}
