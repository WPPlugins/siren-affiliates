<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Registry\Traits;

trait WithDelete
{
    /** @var object[] */
    protected array $registry = [];

    /**
     * @param string|int $id
     * @return void
     */
    public function delete($id): void
    {
        unset($this->registry[$id]);
    }
}