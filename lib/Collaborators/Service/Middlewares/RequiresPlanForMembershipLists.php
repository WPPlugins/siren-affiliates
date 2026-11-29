<?php

namespace Siren\Collaborators\Service\Middlewares;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Collaborators\Service\Services\CollaboratorMembershipLists;
use Siren\Users\Core\Interfaces\PlanGate;

/**
 * Refuses a collaborator create or update that adds someone to a place the
 * plan leaves out, such as a distributor on a plan without distributors.
 * The refusal is the 403 `plan_required` every plan gate gives, naming the
 * capability.
 *
 * Each list declares the capability it needs
 * ({@see \Siren\Collaborators\Core\Interfaces\MembershipList::getRequiredCapability()}),
 * and {@see CollaboratorMembershipLists::adds()} answers what the request
 * adds, the same reading the save makes. So a list that keeps or drops
 * places passes on every plan, and an organization that moved to a lower
 * plan keeps editing the people already in them. A null or empty list adds
 * nothing. A plan that includes the capability passes without any read.
 *
 * Built by {@see CollaboratorMembershipLists::planGate()}.
 */
class RequiresPlanForMembershipLists implements Middleware
{
    /**
     * @param string|null $idParam The field naming the collaborator an update changes, or null for a create.
     */
    public function __construct(
        protected CollaboratorMembershipLists $lists,
        protected PlanGate $plan,
        protected LoggerStrategy $logger,
        protected ?string $idParam = null
    ) {
    }

    /**
     * @throws \Siren\Vendor\PHPNomad\Rest\Exceptions\AuthorizationException When the plan lacks a capability for a list the request adds to.
     * @throws RestException When what the collaborator holds could not be read.
     */
    public function process(Request $request): void
    {
        foreach ($this->lists->all() as $list) {
            $capability = $list->getRequiredCapability();

            if ($capability === null || $this->plan->allows($capability)) {
                continue;
            }

            if ($this->adds($request, $list)) {
                $this->plan->middlewareFor($capability)->process($request);
            }
        }
    }

    /**
     * @throws RestException
     */
    protected function adds(Request $request, \Siren\Collaborators\Core\Interfaces\MembershipList $list): bool
    {
        $collaboratorId = $this->idParam === null ? null : (int) $request->getParam($this->idParam);

        try {
            return $this->lists->adds($request, $list, $collaboratorId) !== [];
        } catch (RecordNotFoundException $e) {
            // Someone the caller cannot see holds nothing here, so every place named counts as added.
            return $this->lists->adds($request, $list, null) !== [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            throw new RestException('Something went wrong when trying to complete the request.', [], 500);
        }
    }
}
