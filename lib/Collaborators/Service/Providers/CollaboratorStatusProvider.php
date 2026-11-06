<?php

namespace Siren\Collaborators\Service\Providers;

use Siren\Collaborators\Core\Interfaces\CollaboratorStatusProvider as CollaboratorStatusProviderInterface;

/**
 * Default implementation of CollaboratorStatusProvider.
 *
 * Centralizes all collaborator status definitions to ensure consistency
 * across create, update, and status-types endpoints.
 */
class CollaboratorStatusProvider implements CollaboratorStatusProviderInterface
{
    /**
     * @inheritDoc
     */
    public function getCreateStatuses(): array
    {
        return ['active', 'inactive', 'pending'];
    }

    /**
     * @inheritDoc
     */
    public function getUpdateStatuses(): array
    {
        return ['active', 'inactive', 'pending', 'rejected'];
    }

    /**
     * @inheritDoc
     */
    public function getStatusOptions(): array
    {
        return [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'pending' => 'Pending',
            'rejected' => 'Rejected',
            // Set only by an invitation, and left by accepting it.
            'invited' => 'Invited',
        ];
    }

    /**
     * @inheritDoc
     */
    public function getStatusTones(): array
    {
        return [
            'active' => 'positive',
            'inactive' => 'negative',
            'pending' => 'warning',
            'rejected' => 'negative',
            'invited' => 'info',
        ];
    }
}
