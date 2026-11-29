<?php

namespace Siren\Core\Core\Traits;

/**
 * A registry's set() that a registry kept for the whole process can take again.
 *
 * PHPNomad's WithGet builds a registered factory the first time it is read and
 * marks the id as built. Its set() replaces the factory but keeps the mark, so
 * once a registry has been read, a second fill (a new request's middleware, or
 * a new service over the same registry) leaves the new factory unbuilt and the
 * next read returns the factory itself in place of what it makes.
 *
 * Use this in place of WithSet in a registry that also uses WithGet. It clears
 * the mark when the id is set again.
 */
trait WithRefillableSet
{
    /** @var array<string, object|null|callable> */
    protected array $registry = [];

    /**
     * @param string $id
     * @param callable(): object $value
     * @return void
     */
    public function set(string $id, callable $value)
    {
        $this->registry[$id] = $value;
        unset($this->initialized[$id]);
    }
}
