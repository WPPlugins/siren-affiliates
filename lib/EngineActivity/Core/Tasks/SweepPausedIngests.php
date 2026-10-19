<?php

namespace Siren\EngineActivity\Core\Tasks;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * Finds every org with paused events waiting and asks for each one's replay.
 *
 * This is how a queue drains when the engine resumes on its own, at the
 * monthly reset or when a cached pause expires, with no request to start it.
 *
 * @see \Siren\EngineActivity\Service\Handlers\HandleSweepPausedIngests
 */
final class SweepPausedIngests implements Task
{
    public static function getId(): string
    {
        return 'siren_sweep_paused_ingests';
    }

    /**
     * @return array<string, never>
     */
    public function toPayload(): array
    {
        return [];
    }

    /**
     * @param array<mixed> $payload
     */
    public static function fromPayload(array $payload): static
    {
        return new static();
    }
}
