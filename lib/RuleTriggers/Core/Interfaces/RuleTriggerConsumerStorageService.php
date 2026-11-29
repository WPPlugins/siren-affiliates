<?php

namespace Siren\RuleTriggers\Core\Interfaces;

/**
 * Reads the registered rule trigger consumers, filling the registry the
 * first time.
 */
interface RuleTriggerConsumerStorageService
{
    /** @return array<string, RuleTriggerConsumer> In registration order. */
    public function getAll(): array;
}
