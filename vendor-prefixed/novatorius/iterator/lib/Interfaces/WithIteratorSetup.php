<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Iterator\Interfaces;

use Siren\Vendor\Novatorius\Iterator\Exceptions\IteratorSetupFailedException;

interface WithIteratorSetup
{
    /**
     * @throws IteratorSetupFailedException
     * @return void
     */
    public function setUp(): void;
}