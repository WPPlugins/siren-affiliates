<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Http;

use Siren\Vendor\PHPNomad\Http\Interfaces\Response as ResponseInterface;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class Response implements ResponseInterface
{
    protected int $status = 200;
    protected array $headers = [];
    protected string $body = '';
    protected ?string $errorMessage = null;

    /** @inheritDoc */
    public function setStatus(int $code)
    {
        $this->status = $code;
        return $this;
    }

    /** @inheritDoc */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** @inheritDoc */
    public function setHeader(string $name, string $value)
    {
        if (preg_match('/[\r\n]/', $name . $value)) {
            throw new \InvalidArgumentException('Header name/value must not contain CR or LF characters.');
        }

        $this->headers[$name] = $value;
        return $this;
    }

    /** @inheritDoc */
    public function getHeader(string $name)
    {
        return Arr::get($this->headers, $name);
    }

    /** @inheritDoc */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /** @inheritDoc */
    public function setBody(string $body)
    {
        $this->body = $body;
        $this->errorMessage = null;
        return $this;
    }

    /** @inheritDoc */
    public function setJson($data)
    {
        $this->body = json_encode($data);
        $this->errorMessage = null;
        return $this->setHeader('Content-Type', 'application/json');
    }

    /** @inheritDoc */
    public function getJson(): array
    {
        $decoded = json_decode($this->body, true);
        return Arr::wrap($decoded);
    }

    /** @inheritDoc */
    public function getBody(): string
    {
        return $this->body;
    }

    /** @inheritDoc */
    public function setError(string $message, int $code = 400)
    {
        $this->setStatus($code)->setJson(['error' => $message]);
        $this->errorMessage = $message;
        return $this;
    }

    /** @inheritDoc */
    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    /** @inheritDoc */
    public function getResponse()
    {
        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }

        echo $this->body;
    }
}
