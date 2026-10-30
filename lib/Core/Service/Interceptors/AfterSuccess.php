<?php

namespace Siren\Core\Service\Interceptors;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;

/**
 * Runs a step after the controller answered with a success, in its place
 * among the interceptors.
 *
 * A step that has to follow the listeners an earlier interceptor's event
 * runs, such as announcing what an edit's listeners bound, goes after that
 * interceptor.
 */
class AfterSuccess implements Interceptor
{
    /** @var callable(): mixed */
    protected $step;

    /**
     * @param callable(): mixed $step
     */
    public function __construct(callable $step)
    {
        $this->step = $step;
    }

    /** @inheritDoc */
    public function process(Request $request, Response $response): void
    {
        if ($response->getStatus() < 400) {
            ($this->step)();
        }
    }
}
