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

interface HasInterceptors
{
    /**
     * @param Request $request
     * @param Response $response
     * @return Interceptor[]
     * @throws RestException
     */
    public function getInterceptors(Request $request, Response $response): array;
}