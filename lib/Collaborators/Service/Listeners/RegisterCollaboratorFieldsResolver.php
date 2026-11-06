<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorFields;
use Siren\Core\Service\Services\OwnerScopeService;
use stdClass;

/**
 * The `fields` field on a collaborator: the custom fields the merchant keeps
 * about them, as an object of key and value. The collaborator page reads it
 * with `GET /collaborators/{id}?fields=...,fields`.
 *
 * The merchant may keep notes a collaborator should not read, so a session
 * bound to one collaborator, such as the portal, gets null. A collaborator
 * with no fields gets an empty object, never a list.
 *
 * @implements CanHandle<CollaboratorResolverRegistryInitiated>
 */
class RegisterCollaboratorFieldsResolver implements CanHandle
{
    public function __construct(
        protected CollaboratorFields $fields,
        protected CurrentUserResolverStrategy $currentUser,
        protected OwnerScopeService $ownerScope,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param CollaboratorResolverRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $orgWide = null;

        $event->addResolver('fields', function (Collaborator $collaborator) use (&$orgWide) {
            if ($orgWide === null) {
                $user = $this->currentUser->getCurrentUser();
                $orgWide = $user !== null && $this->ownerScope->isOrgWide($user);
            }

            if (!$orgWide) {
                return null;
            }

            try {
                $values = $this->fields->get($collaborator->getId());
            } catch (DatastoreErrorException $e) {
                // This also covers a site that reads its records from Siren
                // Cloud, which keeps no fields here. The lite build cannot
                // name the Cloud datastore exception, so it is caught as its
                // parent.
                $this->logger->logException($e);

                return new stdClass();
            }

            return $values === [] ? new stdClass() : $values;
        });
    }
}
