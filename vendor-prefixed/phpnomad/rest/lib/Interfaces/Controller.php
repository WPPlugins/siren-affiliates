<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interfaces;

use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

interface Controller
{
    /**
     * @return string
     */
    public function getEndpoint(): string;

    /**
     * Get the response using the provided request.
     *
     * @param Request $request
     * @return Response
     */
    public function getResponse(Request $request): Response;

    /**
     * @return Method::*
     */
    public function getMethod(): string;
}