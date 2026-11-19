<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface HasMiddleware
{
    /**
     * @return Middleware[]
     */
    public function getMiddleware(Input $input): array;
}