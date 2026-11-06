<?php
/**
 * @license proprietary
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface HasMiddleware
{
    public function getMiddleware(Input $input): array;
}
