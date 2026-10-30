<?php

namespace Siren\StoreRecords\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\StoreRecords\Core\Interfaces\StoreRecordKind;
use Siren\StoreRecords\Core\Registries\StoreRecordKindRegistry;

/**
 * Raised the first time something asks which kinds of store records exist.
 * Each kind's domain listens and adds its kind, so the shared services never
 * name one.
 */
final class StoreRecordKindRegistryInitiated implements Event
{
    public function __construct(
        protected readonly StoreRecordKindRegistry $registry
    ) {
    }

    public function addKind(StoreRecordKind $kind): void
    {
        $this->registry->set($kind::getKind(), fn () => $kind);
    }

    public function deleteKind(string $kind): void
    {
        $this->registry->delete($kind);
    }

    public static function getId(): string
    {
        return 'store_record_kind_registry_initiated';
    }
}
