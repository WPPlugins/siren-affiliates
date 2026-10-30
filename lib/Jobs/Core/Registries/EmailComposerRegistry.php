<?php

namespace Siren\Jobs\Core\Registries;

use Siren\Jobs\Core\Interfaces\EmailComposer;

/**
 * The email composers the email job can render with, by kind.
 *
 * @see \Siren\Jobs\Core\Events\EmailComposerRegistryInitiated
 */
class EmailComposerRegistry
{
    /** @var array<string, EmailComposer> */
    protected array $composers = [];

    public function set(EmailComposer $composer): void
    {
        $this->composers[$composer::getKind()] = $composer;
    }

    public function get(string $kind): ?EmailComposer
    {
        return $this->composers[$kind] ?? null;
    }
}
