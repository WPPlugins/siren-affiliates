<?php

namespace Siren\Properties\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorsTable;
use Siren\Migration\Service\Services\MigrationImportService;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Interfaces\RecordReadRestrictions;
use Siren\Properties\Core\Services\ConnectedSiteOwnership;
use Throwable;

/**
 * Shows a connected store the email address of its own collaborators only,
 * and its own held record under the address it sent.
 *
 * A store reads collaborators only through the connector's collaborator
 * rule, which narrows the read ({@see RecordReadRestrictions}). The rule lets
 * a store read collaborators who aren't its own too, those enrolled in a
 * program that runs on it, so its product and coupon panels can name them.
 * Their address is not the store's to read, so it reads as empty.
 *
 * A store's record that waits for a person to confirm it carries an address
 * that reaches no one, so it never matches anyone's account. The held row
 * keeps the address the store sent. A store that read the reserved address
 * back could tell its sign-up named someone the organization already has, so
 * the store reads the address it sent.
 *
 * Any other read, such as a dashboard session's, sees every address as it is.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class ShowStoresTheAddressTheySent implements CanHandle
{
    public function __construct(
        protected ConnectedSiteOwnership $ownership,
        protected RecordReadRestrictions $restrictions,
        protected ?PropertyContextProvider $properties = null,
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

        if (!$this->restrictions->restrictsReadsOf(CollaboratorsTable::class)) {
            return $email;
        }

        if (!$this->isTheStoresOwn($collaborator->getId())) {
            return '';
        }

        if (!str_ends_with(strtolower($email), '@' . MigrationImportService::HELD_EMAIL_DOMAIN)) {
            return $email;
        }

        try {
            $sent = $this->ownership->pendingMerge($collaborator->getId())?->getEmail();
        } catch (Throwable $e) {
            return $email;
        }

        return is_string($sent) && $sent !== '' ? $sent : $email;
    }

    /**
     * Whether the collaborator belongs to the store whose request is running.
     * With no store's Property known, every collaborator counts as its own,
     * as before stores could read anyone else. A lookup that fails counts as
     * not its own, so no address goes out on a guess.
     */
    protected function isTheStoresOwn(int $collaboratorId): bool
    {
        $propertyId = $this->properties?->getWritePropertyId();

        if ($propertyId === null) {
            return true;
        }

        // Asked fresh each time. The listener lives as long as the process,
        // and the answer can change between requests.
        try {
            return $this->ownership->ownsCollaborator($propertyId, $collaboratorId);
        } catch (Throwable $e) {
            return false;
        }
    }
}
