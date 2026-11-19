<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Console;

use Siren\Vendor\PHPNomad\Console\Interfaces\Input as CoreInput;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;

class Input implements CoreInput
{
    protected array $params = [];

    public function __construct(array $params = [])
    {
        $this->params = $params;
    }

    /** @inheritDoc */
    public function getParam(string $name, mixed $default = null): mixed
    {
        return Arr::get($this->params, $name, $default);
    }

    /** @inheritDoc */
    public function hasParam(string $name): bool
    {
        return array_key_exists($name, $this->params);
    }

    /** @inheritDoc */
    public function setParam(string $name, mixed $value): static
    {
        $this->params[$name] = $value;
        return $this;
    }

    /** @inheritDoc */
    public function removeParam(string $name): static
    {
        unset($this->params[$name]);
        return $this;
    }

    /** @inheritDoc */
    public function getParams(): array
    {
        return $this->params;
    }

    /** @inheritDoc */
    public function replaceParams(array $params): static
    {
        $this->params = $params;
        return $this;
    }
}
