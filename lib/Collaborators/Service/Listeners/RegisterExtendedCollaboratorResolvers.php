<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;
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
    protected CollaboratorsDistributorsDatastore $collaboratorsDistributors;
    protected DistributorDatastore $distributors;

    public function __construct(
        ObligationDatastore $obligationDatastore,
        CollaboratorAliasesDatastore $aliasesDatastore,
        CollaboratorsDistributorsDatastore $collaboratorsDistributorsDatastore,
        DistributorDatastore $distributorDatastore
    ) {
        $this->obligations = $obligationDatastore;
        $this->aliases = $aliasesDatastore;
        $this->collaboratorsDistributors = $collaboratorsDistributorsDatastore;
        $this->distributors = $distributorDatastore;
    }

    /**
     * Registers extended field resolvers for collaborators.
     *
     * Adds resolvers for:
     * - unfulfilledObligationCount: Count of pending obligations
     * - fulfilledObligationCount: Count of completed obligations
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
                ['column' => 'status', 'operator' => '=', 'value' => 'pending']
            ]);
        });

        $event->addResolver('fulfilledObligationCount', function (Collaborator $collaborator) {
            return $this->obligations->countAndWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()],
                ['column' => 'status', 'operator' => '=', 'value' => 'complete']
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

        $event->addResolver('distributorId', function (Collaborator $collaborator) {
            try {
                $junctions = $this->collaboratorsDistributors->andWhere([
                    ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()]
                ]);

                // Return the first distributor ID (for backward compatibility)
                return !empty($junctions) ? $junctions[0]->getDistributorId() : null;
            } catch (RecordNotFoundException $e) {
                return null;
            }
        });

        $event->addResolver('distributors', function (Collaborator $collaborator) {
            try {
                $junctions = $this->collaboratorsDistributors->andWhere([
                    ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaborator->getId()]
                ]);

                return array_map(function ($junction) {
                    $distributorId = $junction->getDistributorId();
                    try {
                        $distributor = $this->distributors->find($distributorId);
                        return [
                            'id' => $distributorId,
                            'name' => $distributor->getName(),
                        ];
                    } catch (RecordNotFoundException $e) {
                        return [
                            'id' => $distributorId,
                            'name' => null,
                        ];
                    }
                }, $junctions);
            } catch (RecordNotFoundException $e) {
                return [];
            }
        });
    }
}