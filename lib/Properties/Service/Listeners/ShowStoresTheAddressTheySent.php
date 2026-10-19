<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorsTable;
use Siren\Migration\Service\Services\MigrationImportService;
use Siren\Properties\Core\Interfaces\RecordReadRestrictions;
use Siren\Properties\Core\Services\ConnectedSiteOwnership;
use Throwable;

/**
 * Shows a connected store its own held record under the address it sent.
 *
 * A store's record that waits for a person to confirm it carries an address
 * that reaches no one, so it never matches anyone's account. The held row
 * keeps the address the store sent. A store that read the reserved address
 * back could tell its sign-up named someone the organization already has.
 *
 * A store reads collaborators only through the connector's collaborator
 * rule, which limits the read to the store's own collaborators
 * ({@see RecordReadRestrictions}). So when collaborator reads are limited
 * that way, a held record in the answer is the store's own, and its `email`
 * field is the address the store sent. Any other read, such as a dashboard
 * session's, sees the record as it is, and another store can't read it.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class ShowStoresTheAddressTheySent implements CanHandle
{
    public function __construct(
        protected ConnectedSiteOwnership $ownership,
        protected RecordReadRestrictions $restrictions,
    ) {
    }

    /** @param CollaboratorResolverRegistryInitiated $event */
    public function handle(Event $event): void
    {
        $event->addResolver('email', fn (Collaborator $collaborator): string => $this->addressFor($collaborator));
    }

    protected function addressFor(Collaborator $collaborator): string
    {
        $email = (string) $collaborator->getEmail();

        if (!str_ends_with(strtolower($email), '@' . MigrationImportService::HELD_EMAIL_DOMAIN)
            || !$this->restrictions->restrictsReadsOf(CollaboratorsTable::class)) {
            return $email;
        }

        try {
            $sent = $this->ownership->pendingMerge($collaborator->getId())?->getEmail();
        } catch (Throwable $e) {
            return $email;
        }

        return is_string($sent) && $sent !== '' ? $sent : $email;
    }
}
