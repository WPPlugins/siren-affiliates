<?php

namespace Siren\Core\Service\Interceptors;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Interceptor;

/**
 * Runs another interceptor only when the controller answered with a success.
 *
 * The create and update controllers broadcast an action event from an
 * interceptor, and listeners of that event write the record's related rows.
 * An interceptor runs whatever the controller returned, so when a create
 * failed the listeners still ran, with a record id of 0 read from the error
 * body. That is how a failed collaborator create left tracking codes that
 * belonged to collaborator 0.
 */
class OnSuccess implements Interceptor
{
    protected Interceptor $inner;

    public function __construct(Interceptor $inner)
    {
        $this->inner = $inner;
    }

    /** @inheritDoc */
    public function process(Request $request, Response $response): void
    {
        if ($response->getStatus() < 400) {
            $this->inner->process($request, $response);
        }
    }
}
