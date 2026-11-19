<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

interface Interceptor
{
    /**
     * Process the response.
     *
     * @param Request $request
     * @param Response $response
     * @return void
     * @throws RestException
     */
    public function process(Request $request, Response $response): void;
}