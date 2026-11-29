<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Interceptors;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;

class EventInterceptor implements Interceptor
{
    protected EventStrategy $eventStrategy;

    /**
     * @var callable(): Event
     */
    protected $eventGetter;

    public function __construct(callable $eventGetter, EventStrategy $eventStrategy)
    {
        $this->eventGetter = $eventGetter;
        $this->eventStrategy = $eventStrategy;
    }

    public function process(Request $request, Response $response): void
    {
        $this->eventStrategy->broadcast(($this->eventGetter)());
    }
}