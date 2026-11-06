<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

interface WebController
{
    /**
     * Modifies the provided response, adding the body.
     *
     * @param Response $response
     * @return Response
     */
    public function response(Response $response): Response;
}
