<?php

namespace Siren\Notes\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Notes\Core\Registries\NoteSourceDataResolverRegistry;

/**
 * Broadcast the first time the extended note resolvers need to resolve
 * source data for a note. Listeners call {@see addResolver()} to register
 * per-sourceType handlers; see {@see NoteSourceDataResolverRegistry}.
 */
final class NoteSourceDataResolverRegistryInitiated implements Event
{
    public function __construct(protected readonly NoteSourceDataResolverRegistry $registry)
    {
    }

    /**
     * @param callable(int): array<string, mixed> $resolver
     */
    public function addResolver(string $sourceType, callable $resolver): void
    {
        $this->registry->set($sourceType, $resolver);
    }

    public static function getId(): string
    {
        return 'note_source_data_resolver_registry_initiated';
    }
}
