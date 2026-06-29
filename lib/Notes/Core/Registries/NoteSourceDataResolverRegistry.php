<?php

namespace Siren\Notes\Core\Registries;

/**
 * Per-sourceType resolvers that turn a `(sourceType, sourceId)` pair into the
 * flat data array used by blueprint interpolation.
 *
 * Keyed by sourceType ('collaborator', 'obligation', 'org', …). Each callable
 * receives the int id and returns an array<string, mixed>. A missing type or
 * a callable that throws {@see RecordNotFoundException} resolves to [].
 *
 * Modules register their own entries so the set of supported source types
 * tracks the build: SaaS registers 'org', WordPress does not. This is what
 * lets the extended note resolvers stop hard-depending on OrgDatastore and
 * run on builds where orgs aren't a concept.
 */
class NoteSourceDataResolverRegistry
{
    /** @var array<string, callable(int): array<string, mixed>> */
    protected array $resolvers = [];

    /**
     * @param callable(int): array<string, mixed> $resolver
     */
    public function set(string $sourceType, callable $resolver): void
    {
        $this->resolvers[$sourceType] = $resolver;
    }

    public function has(string $sourceType): bool
    {
        return isset($this->resolvers[$sourceType]);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(string $sourceType, int $sourceId): array
    {
        if (!isset($this->resolvers[$sourceType])) {
            return [];
        }

        return ($this->resolvers[$sourceType])($sourceId);
    }
}
