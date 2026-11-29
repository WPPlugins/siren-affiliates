<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Console\Interfaces;

interface HasInterceptors
{
    /**
     * @param Input $input
     * @return Interceptor[]
     */
    public function getInterceptors(Input $input): array;
}