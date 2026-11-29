<?php

namespace Siren\RuleTriggers\Core\Registries;

use Siren\RuleTriggers\Core\Interfaces\RuleTriggerRecordReader;

/**
 * The registered record readers, by record type. Registering a type again
 * replaces its reader.
 *
 * It holds readers and decides nothing.
 * {@see \Siren\RuleTriggers\Service\Services\RegisteredRuleTriggerRecords}
 * fills and reads it.
 *
 * @see \Siren\RuleTriggers\Core\Events\RuleTriggerRecordReadersInitiated
 */
final class RuleTriggerRecordReaderRegistry
{
    /** @var array<string, RuleTriggerRecordReader> */
    private array $readers = [];

    /** @var list<string> */
    private array $registered = [];

    public function set(RuleTriggerRecordReader $reader): void
    {
        $type = $reader->getRecordType();
        $this->readers[$type] = $reader;

        if (!in_array($type, $this->registered, true)) {
            $this->registered[] = $type;
        }
    }

    public function delete(string $recordType): void
    {
        unset($this->readers[$recordType]);
    }

    public function get(string $recordType): ?RuleTriggerRecordReader
    {
        return $this->readers[$recordType] ?? null;
    }

    /** @return list<string> Every type ever set, in the order first set, including types deleted since. */
    public function registered(): array
    {
        return $this->registered;
    }
}
