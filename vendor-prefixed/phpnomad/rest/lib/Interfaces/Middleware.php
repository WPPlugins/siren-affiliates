<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

interface Middleware
{
    /**
     * Process the request.
     *
     * @param Request $request
     * @return void
     * @throws RestException
     */
    public function process(Request $request): void;
}