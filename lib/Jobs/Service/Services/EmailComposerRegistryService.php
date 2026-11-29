<?php

namespace Siren\Jobs\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Jobs\Core\Events\EmailComposerRegistryInitiated;
use Siren\Jobs\Core\Interfaces\EmailComposer;
use Siren\Jobs\Core\Registries\EmailComposerRegistry;

/**
 * Resolves email composers by kind. The first lookup in a request
 * broadcasts {@see EmailComposerRegistryInitiated} so domains register
 * theirs. Later lookups read the registry directly.
 */
class EmailComposerRegistryService
{
    protected bool $ran = false;

    public function __construct(
        protected EmailComposerRegistry $registry,
        protected EventStrategy $events
    ) {
    }

    public function find(string $kind): ?EmailComposer
    {
        $this->initiate();

        return $this->registry->get($kind);
    }

    /**
     * The steps a job of this kind finishes once its email went.
     *
     * @return list<\Siren\Jobs\Core\Interfaces\SentEmailStep>
     */
    public function sentSteps(string $kind): array
    {
        $this->initiate();

        return $this->registry->sentSteps($kind);
    }

    protected function initiate(): void
    {
        if (!$this->ran) {
            $this->events->broadcast(new EmailComposerRegistryInitiated($this->registry));
            $this->ran = true;
        }
    }
}
