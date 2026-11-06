<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Rest\Traits;

use Siren\Vendor\PHPNomad\Rest\Interfaces\HasEndpointBase;

trait WithEndpointBase
{
    protected HasEndpointBase $endpointBaseConfigProvider;

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . $this->getEndpointTail();
    }

    abstract protected function getEndpointTail(): string;
}