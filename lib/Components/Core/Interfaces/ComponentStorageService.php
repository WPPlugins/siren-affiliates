<?php

namespace Siren\Components\Core\Interfaces;

interface ComponentStorageService
{
    /**
     * Removes a component from storage by its unique identifier.
     *
     * @param string $id The unique identifier of the component to remove.
     * @return void
     */
    public function delete(string $id): void;

    /**
     * Retrieves a component by its ID for a specific group and type.
     *
     * @param string $group The group (e.g., 'programs_table')
     * @param string $type The type (e.g., 'column')
     * @param string $id The unique identifier of the component
     * @return Component|null The component instance, or null if not found.
     */
    public function get(string $group, string $type, string $id): ?Component;

    /**
     * Retrieves all components for a specific group and type.
     *
     * @param string $group The group (e.g., 'programs_table')
     * @param string $type The type (e.g., 'column')
     * @return Component[] Array of components
     */
    public function getComponents(string $group, string $type): array;
}
