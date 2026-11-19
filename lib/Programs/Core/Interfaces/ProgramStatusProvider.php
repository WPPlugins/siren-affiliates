<?php

namespace Siren\Programs\Core\Interfaces;

/**
 * The one list of program statuses. The create and update routes' validations,
 * the bulk actions and the status-types route all read it, so they can't
 * disagree. Follows CollaboratorStatusProvider.
 */
interface ProgramStatusProvider
{
    /**
     * The statuses a create may send: `active`, `inactive`, `draft`.
     *
     * @return string[]
     */
    public function getCreateStatuses(): array;

    /**
     * The statuses an update may send: `active`, `inactive`, `draft` and
     * `deleted`, which stays because update accepted it on main.
     * ProgramStatusGuard then decides which of them this program may take.
     *
     * @return string[]
     */
    public function getUpdateStatuses(): array;

    /**
     * Labels for the status-types route: `active` Active, `inactive` Inactive,
     * `draft` Draft, `deleted` Trashed.
     *
     * @return array<string, string>
     */
    public function getStatusOptions(): array;

    /**
     * Tones for the status-types route: `active` positive, `inactive`
     * negative, `draft` neutral, `deleted` negative.
     *
     * @return array<string, string>
     */
    public function getStatusTones(): array;
}
