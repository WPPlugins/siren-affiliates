<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface HasInterceptors
{
    public function getInterceptors(Input $input): array;
}
