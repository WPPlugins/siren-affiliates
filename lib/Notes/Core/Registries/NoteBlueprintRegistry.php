<?php

namespace Siren\Notes\Core\Registries;

use Siren\Vendor\PHPNomad\Registry\Interfaces\CanDelete;
use Siren\Vendor\PHPNomad\Registry\Traits\WithDelete;

/**
 * Stores note blueprint resolvers keyed by blueprint id.
 *
 * Each blueprint resolver receives the note's resolved source data and returns
 * a template string with `{placeholder}` tokens that are interpolated downstream
 * by `NoteBlueprintProvider::processNoteContent()`.
 */
class NoteBlueprintRegistry implements CanDelete
{
    use WithDelete;

    /** @var array<string, callable(array<string, mixed>): string> */
    protected array $registry = [];

    /**
     * @param string $id
     * @param callable(array<string, mixed>): string $resolver
     */
    public function set(string $id, callable $resolver): void
    {
        $this->registry[$id] = $resolver;
    }

    /**
     * @return (callable(array<string, mixed>): string)|null
     */
    public function get(string $id): ?callable
    {
        return $this->registry[$id] ?? null;
    }
}
