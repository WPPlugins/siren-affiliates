<?php

namespace Siren\EngineActivity\Service\Providers;

use Siren\EngineActivity\Core\Interfaces\EngineGate;

/**
 * The default gate: always open. Platforms with a billing relationship
 * (SaaS) bind a real standing-aware gate over this.
 */
class OpenEngineGate implements EngineGate
{
    public function isOpen(): bool
    {
        return true;
    }

    public function closedReason(): string
    {
        return '';
    }
}
