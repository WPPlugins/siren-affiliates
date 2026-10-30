<?php

namespace Siren\StoreRecords\Service\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKinds;
use Siren\StoreRecords\Core\Registries\StoreRecordKindRegistry;

/**
 * Fills the kind registry the first time it is read, as the other Siren
 * registries do ({@see \Siren\Jobs\Service\Services\JobExecutorRegistryService}).
 */
class StoreRecordKindRegistryService implements StoreRecordKinds
{
    protected bool $ran = false;

    public function __construct(
        protected StoreRecordKindRegistry $registry,
        protected EventStrategy $events
    ) {
    }

    protected function init(): void
    {
        if (!$this->ran) {
            $this->ran = true;
            $this->events->broadcast(new StoreRecordKindRegistryInitiated($this->registry));
        }
    }

    public function get(string $kind): ?StoreRecordKind
    {
        $this->init();
        $found = $this->registry->get($kind);

        return $found instanceof StoreRecordKind ? $found : null;
    }

    /** @inheritDoc */
    public function all(): array
    {
        $this->init();
        $kinds = [];

        foreach ($this->registry->getAll() as $key => $kind) {
            if ($kind instanceof StoreRecordKind) {
                $kinds[(string) $key] = $kind;
            }
        }

        return $kinds;
    }
}
