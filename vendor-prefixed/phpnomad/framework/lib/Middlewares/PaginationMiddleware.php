<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Framework\Middlewares;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class PaginationMiddleware implements Middleware
{
    public function process(Request $request): void
    {
        if (!$request->hasParam('number')) {
            $request->setParam('number', 10);
        }

        if ($request->getParam('number') > 50) {
            $request->setParam('number', 50);
        }

        if (!$request->hasParam('offset')) {
            $request->setParam('offset', 0);
        }
    }
}