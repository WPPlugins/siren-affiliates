<?php

namespace Siren\Programs\Service\Providers;

use Siren\Programs\Core\Interfaces\ProgramStatusProvider as ProgramStatusProviderInterface;

/**
 * Siren's program statuses. See the interface for the values.
 */
class ProgramStatusProvider implements ProgramStatusProviderInterface
{
    /** @inheritDoc */
    public function getCreateStatuses(): array
    {
        return ['active', 'inactive', 'draft'];
    }

    /** @inheritDoc */
    public function getUpdateStatuses(): array
    {
        // `deleted` is the trash, which an update has always been able to send.
        return ['active', 'inactive', 'draft', 'deleted'];
    }

    /** @inheritDoc */
    public function getStatusOptions(): array
    {
        return [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'draft' => 'Draft',
            'deleted' => 'Trashed',
        ];
    }

    /** @inheritDoc */
    public function getStatusTones(): array
    {
        return [
            'active' => 'positive',
            'inactive' => 'negative',
            'draft' => 'neutral',
            'deleted' => 'negative',
        ];
    }
}
