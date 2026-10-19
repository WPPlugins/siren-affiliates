<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface HasMiddleware
{
    public function getMiddleware(Input $input): array;
}
