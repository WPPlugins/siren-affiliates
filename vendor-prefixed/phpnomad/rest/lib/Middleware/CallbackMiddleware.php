<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Middleware;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;

class CallbackMiddleware implements Middleware
{
    /**
     * @var callable
     */
    protected $callback;

    public function __construct(callable $callback)
    {
        $this->callback = $callback;
    }

    /**
     * @inheritDoc
     */
    public function process(Request $request): void
    {
        ($this->callback)($request);
    }
}