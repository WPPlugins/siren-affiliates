<?php

namespace Siren\Collaborators\Core\Interfaces;

/**
 * Provides the allowed status values for collaborators.
 *
 * Centralizes status definitions to ensure consistency across
 * create, update, and status-type endpoints.
 */
interface CollaboratorStatusProvider
{
    /**
     * Gets all status values that can be assigned when creating a collaborator.
     *
     * @return string[]
     */
    public function getCreateStatuses(): array;

    /**
     * Gets all status values that can be assigned when updating a collaborator.
     *
     * @return string[]
     */
    public function getUpdateStatuses(): array;

    /**
     * Gets the display options for status types (used by status-types endpoint).
     *
     * @return array<string, string> Map of status value to display label
     */
    public function getStatusOptions(): array;

    /**
     * Gets the tone/styling for each status (used by status-types endpoint).
     *
     * @return array<string, string> Map of status value to tone identifier
     */
    public function getStatusTones(): array;
}
