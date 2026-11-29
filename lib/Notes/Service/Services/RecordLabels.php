<?php

namespace Siren\Notes\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Core\Registries\NoteSourceDataResolverRegistry;
use Siren\Notes\Core\Support\HandwrittenNote;

/**
 * The name a note shows for each record its text names, such as a
 * program's name for `{program:42}`, read the way a note's history reads it
 * ({@see NoteHistory}). A record with no name, or one the site no longer
 * has, reads by its type and number, such as "Program #42".
 */
class RecordLabels
{
    private bool $registryInitialised = false;

    public function __construct(
        protected NoteSourceDataResolverRegistry $records,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * The name shown for each record the text names, keyed `type:id`.
     *
     * @return array<string, string>
     */
    public function inText(string $text): array
    {
        $labels = [];

        foreach (HandwrittenNote::tokensIn($text) as $token) {
            $labels[$token['sourceType'] . ':' . $token['sourceId']] = $this->of($token['sourceType'], $token['sourceId']);
        }

        return $labels;
    }

    public function of(string $type, int $id): string
    {
        if (!$this->registryInitialised) {
            $this->events->broadcast(new NoteSourceDataResolverRegistryInitiated($this->records));
            $this->registryInitialised = true;
        }

        try {
            return HandwrittenNote::labelFor($type, $id, $this->records->resolve($type, $id));
        } catch (\Throwable $e) {
            $this->logger->logException($e instanceof \Exception ? $e : new \Exception($e->getMessage(), 0, $e));

            return HandwrittenNote::fallbackLabel($type, $id);
        }
    }
}
