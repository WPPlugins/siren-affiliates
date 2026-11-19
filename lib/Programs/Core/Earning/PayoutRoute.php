<?php

namespace Siren\Programs\Core\Earning;

/**
 * How the org sends one currency's payable rewards on its own, and whether
 * she has set up where to receive them.
 */
final class PayoutRoute
{
    /**
     * @param bool|null $ready Whether Siren holds her destination for the method. Null when that couldn't be read, which the chart says as unknown, never as "not set up".
     */
    public function __construct(
        public readonly Currency $currency,
        public readonly PayoutMethod $method,
        public readonly ?bool $ready,
    ) {
    }

    /** @return array{currency: string, method: string, ready: bool|null} */
    public function toArray(): array
    {
        return ['currency' => $this->currency->code, 'method' => $this->method->value, 'ready' => $this->ready];
    }
}
