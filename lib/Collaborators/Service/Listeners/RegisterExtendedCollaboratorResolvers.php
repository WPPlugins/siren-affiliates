<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;

/**
 * Registers extended collaborator field resolvers for obligation counts and aliases.
 *
 * These resolvers require Service-layer dependencies (datastores) and provide
 * enriched data beyond basic collaborator model fields.
 */
class RegisterExtendedCollaboratorResolvers implements CanHandle
{
    protected ObligationDatastore $obligations;
    protected CollaboratorAliasesDatastore $aliases;
    protected EngagementDatastore $engagements;

    public function __construct(
        ObligationDatastore $obligationDatastore,
        CollaboratorAliasesDatastore $aliasesDatastore,
        EngagementDatastore $engagementDatastore
    ) {
        $this->obligations = $obligationDatastore;
        $this->aliases = $aliasesDatastore;
        $this->engagements = $engagementDatastore;
    }

    /**
     * Registers extended field resolvers for collaborators.
     *
     * Adds resolvers for:
     * - unfulfilledObligationCount: Count of approved obligations, owed and not yet paid
     * - fulfilledObligationCount: Count of completed obligations
     * - engagementsCount: Count of every engagement credited to the collaborator
     * - aliases: All alias codes for the collaborator
     * - referralCode: The current tracking alias code (convenience field)
     *
     * @param CollaboratorResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        $event->addResolver('unfulfilledObligationCount', function (Collaborator $collaborator) {
            return $this->obligations->countAndWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()],
                ['column' => 'status', 'operator' => '=', 'value' => 'approved']
            ]);
        });

        $event->addResolver('fulfilledObligationCount', function (Collaborator $collaborator) {
            return $this->obligations->countAndWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()],
                ['column' => 'status', 'operator' => '=', 'value' => 'complete']
            ]);
        });

        // The collaborator screens have always shown this figure, but nothing resolved it, so
        // it read 0 for everyone. It counts the same rows GET /engagements?collaboratorId=
        // returns, so the number on the collaborator page matches the engagements list.
        $event->addResolver('engagementsCount', function (Collaborator $collaborator) {
            return $this->engagements->countAndWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()],
            ]);
        });

        $event->addResolver('aliases', function (Collaborator $collaborator) {
            try {
                $aliases = $this->aliases->andWhere([
                    ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()]
                ]);

                return array_map(fn(Alias $alias) => [
                    'code' => $alias->getCode(),
                    'type' => $alias->getType(),
                    'issuedDate' => $alias->getIssuedDate(),
                ], $aliases);
            } catch (RecordNotFoundException $e) {
                return [];
            }
        });

        $event->addResolver('referralCode', function (Collaborator $collaborator) {
            try {
                $alias = $this->aliases->getAliasForCollaborator($collaborator->getId(), 'tracking');
                return $alias->getCode();
            } catch (RecordNotFoundException $e) {
                return null;
            }
        });
    }
}