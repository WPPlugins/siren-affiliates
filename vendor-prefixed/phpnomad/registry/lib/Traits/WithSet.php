<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Registry\Traits;

namespace Siren\Vendor\PHPNomad\Registry\Traits;

trait WithSet
{
    /** @var object[] */
    protected array $registry = [];

    /**
     * @param string $id
     * @param callable(): object $value
     * @return void
     */
    public function set(string $id, callable $value)
    {
        $this->registry[$id] = $value;
    }
}