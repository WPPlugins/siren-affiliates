<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Iterator\Interfaces;

use Siren\Vendor\Novatorius\Iterator\Exceptions\IteratorTeardownFailedException;

interface WithIteratorTeardown
{
    /**
     * @throws IteratorTeardownFailedException
     * @return void
     */
    public function tearDown(): void;
}