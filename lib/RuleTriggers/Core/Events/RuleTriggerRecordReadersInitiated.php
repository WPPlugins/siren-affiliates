<?php

namespace Siren\RuleTriggers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\RuleTriggers\Core\Interfaces\RuleTriggerRecordReader;
use Siren\RuleTriggers\Core\Registries\RuleTriggerRecordReaderRegistry;

/**
 * Fires the first time a trigger setting's records are looked up, and again
 * on the next lookup if a handler threw. A module adds the reader for each
 * record type it owns.
 *
 * The registry fills once per process and serves every org, so a handler
 * must not read the current org. A reader reads it when it's asked.
 */
final class RuleTriggerRecordReadersInitiated implements Event
{
    public function __construct(private readonly RuleTriggerRecordReaderRegistry $registry)
    {
    }

    public function addReader(RuleTriggerRecordReader $reader): void
    {
        $this->registry->set($reader);
    }

    public function deleteReader(string $recordType): void
    {
        $this->registry->delete($recordType);
    }

    public static function getId(): string
    {
        return 'rule_trigger_record_readers_initiated';
    }
}
