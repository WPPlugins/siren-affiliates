<?php

namespace Siren\Jobs\Core\Registries;

use Siren\Jobs\Core\Interfaces\EmailComposer;
use Siren\Jobs\Core\Interfaces\SentEmailStep;

/**
 * The email composers the email job can render with, by kind, and the steps
 * a job of each kind finishes once its email went.
 *
 * @see \Siren\Jobs\Core\Events\EmailComposerRegistryInitiated
 */
class EmailComposerRegistry
{
    /** @var array<string, EmailComposer> */
    protected array $composers = [];

    /** @var array<string, list<SentEmailStep>> */
    protected array $sentSteps = [];

    public function set(EmailComposer $composer): void
    {
        $this->composers[$composer::getKind()] = $composer;
    }

    public function get(string $kind): ?EmailComposer
    {
        return $this->composers[$kind] ?? null;
    }

    public function addSentStep(string $kind, SentEmailStep $step): void
    {
        $this->sentSteps[$kind][] = $step;
    }

    /**
     * @return list<SentEmailStep>
     */
    public function sentSteps(string $kind): array
    {
        return $this->sentSteps[$kind] ?? [];
    }
}
