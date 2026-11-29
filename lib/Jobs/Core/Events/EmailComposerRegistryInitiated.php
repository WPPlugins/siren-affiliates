<?php

namespace Siren\Jobs\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Interfaces\EmailComposer;
use Siren\Jobs\Core\Interfaces\SentEmailStep;
use Siren\Jobs\Core\Registries\EmailComposerRegistry;

/**
 * Broadcast once per request the first time the email job looks up a
 * composer. Each domain that queues emails listens, with its composers
 * injected, and adds them. Nothing is built until an email job runs.
 *
 * @see \Siren\Jobs\Service\Services\EmailComposerRegistryService
 */
final class EmailComposerRegistryInitiated implements Event
{
    public function __construct(protected readonly EmailComposerRegistry $registry)
    {
    }

    /**
     * Registers a composer under its {@see EmailComposer::getKind()}.
     */
    public function addComposer(EmailComposer $composer): void
    {
        $this->registry->set($composer);
    }

    /**
     * Registers a step the job of this kind finishes once its email went
     * ({@see SentEmailStep}). Steps run in the order they were added.
     */
    public function addSentStep(string $kind, SentEmailStep $step): void
    {
        $this->registry->addSentStep($kind, $step);
    }

    public static function getId(): string
    {
        return 'siren_email_composer_registry_initiated';
    }
}
