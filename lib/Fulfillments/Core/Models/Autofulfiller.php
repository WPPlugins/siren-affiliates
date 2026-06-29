<?php

namespace Siren\Fulfillments\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;

final class Autofulfiller implements DataModel
{
    protected string $currency;
    protected string $method;

    public function __construct(
        string $currency,
        string $method
    )
    {
        $this->method = $method;
        $this->currency = $currency;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getIdentity(): array
    {
        return ['currency' => $this->getCurrency()];
    }
}