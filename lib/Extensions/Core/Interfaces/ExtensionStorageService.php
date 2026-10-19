<?php

namespace Siren\Extensions\Core\Interfaces;


interface ExtensionStorageService
{
    /**
     * Removes an extension from storage by its unique identifier.
     *
     * @param string $id The unique identifier of the extension to remove.
     * @return void
     */
    public function delete(string $id);

    /**
     * Retrieves an extension by its unique identifier.
     *
     * @param string $id The unique identifier of the extension to retrieve.
     * @return Extension|null The extension instance if found, null otherwise.
     */
    public function get(string $id): ?Extension;

    /**
     * @param string $id
     * @param callable $modelGetter
     * @return mixed
     */
    public function add(string $id, callable $modelGetter);

    public function getExtensions(): array;

    /** Returns whether an active extension supports all requested features. */
    public function extensionsSupportFeatures(string $feature, string ...$features): bool;
}
