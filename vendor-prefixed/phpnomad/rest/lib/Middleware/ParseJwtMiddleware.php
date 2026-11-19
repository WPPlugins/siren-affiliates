<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Middleware;

use Siren\Vendor\PHPNomad\Auth\Exceptions\JwtException;
use Siren\Vendor\PHPNomad\Auth\Services\JwtService;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class ParseJwtMiddleware implements Middleware
{
    protected string $requestKey;
    protected JwtService $service;

    public function __construct(JwtService $service, string $requestKey = 'jwt')
    {
        $this->service = $service;
        $this->requestKey = $requestKey;
    }

    public function process(Request $request): void
    {
        $jwt = $request->getParam($this->requestKey);
        try {
            $token = $this->service->decodeJwt($jwt);

            $request->setParam('jwt', $token);
        } catch (JwtException $e) {
            throw new RestException('Invalid Token', [], 400);
        }
    }
}