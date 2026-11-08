<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Loader\Traits;

trait CanConditionallyLoad
{
    /** @inheritDoc */
    public function load(): void
    {
        if($this->shouldLoad()) {
            $this->loadItem();
        }
    }

    /**
     * @return void
     */
    abstract protected function loadItem(): void;

    /**
     * @return bool
     */
    abstract public function shouldLoad(): bool;
}