<?php

namespace Siren\EngineActivity\Service\Providers;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\EngineActivity\Core\Interfaces\EngineGate;
use Siren\EngineActivity\Core\Interfaces\PausedIngestQueue;
use Siren\EngineActivity\Core\Models\PausedIngest;

/**
 * The default queue: it keeps nothing.
 *
 * An event has to wait only while the gate is closed, and since nothing is
 * kept, the endpoint answers 429 as it always has. Platforms with no billing
 * relationship never close the gate, so for them nothing changes at all.
 * The SaaS binds {@see \Siren\EngineActivity\Service\Services\DurablePausedIngestQueue}.
 */
class RefusingPausedIngestQueue implements PausedIngestQueue
{
    public function __construct(protected EngineGate $gate)
    {
    }

    public function mustQueue(): bool
    {
        return !$this->gate->isOpen();
    }

    public function hasWaiting(): bool
    {
        return false;
    }

    public function hasRoom(): bool
    {
        return false;
    }

    public function queue(string $kind, Request $request, ?int $opportunityId = null): ?PausedIngest
    {
        return null;
    }

    public function summary(): array
    {
        return ['waiting' => 0, 'failed' => 0, 'oldestWaiting' => null];
    }

    public function requestReplay(): void
    {
    }
}
