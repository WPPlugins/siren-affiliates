<?php

namespace Siren\Customers\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Service\Services\CustomerLinkService;
use Siren\Customers\Service\Services\CustomerPresenter;
use Siren\Customers\Service\Services\CustomerReach;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;
use Throwable;

/**
 * Links a customer to a collaborator for life, or unlinks them.
 *
 * - `POST /customers/{id}/collaborators` with `{"collaboratorId": 12}` links.
 * - `DELETE /customers/{id}/collaborators/{collaboratorId}` unlinks.
 *
 * A customer may be linked to several collaborators. Each of the customer's
 * opportunities follows, so lifetime commissions read the change on every
 * one of them. It uses the opportunity grant, which is what editing a
 * lifetime link needs today.
 *
 * Recording customers is open to every plan, but linking one to a collaborator
 * is Plus. Both routes ask the plan in force, which is the org's plan on Siren
 * Cloud and the installed build's tier on WordPress, where these routes load
 * in Lite and Essentials too. Links made before a downgrade stay in place and
 * keep crediting, because nothing here removes them and the sale-time reads
 * don't ask the plan.
 */
class LinkCustomerToCollaborator implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCustomerErrors;

    public function __construct(
        protected Response $response,
        protected CustomerLinkService $links,
        protected CustomerRecordKind $kind,
        protected CollaboratorDatastore $collaborators,
        protected CustomerPresenter $presenter,
        protected CustomerReach $reach,
        protected LoggerStrategy $logger,
        protected CurrentUserResolverStrategy $users,
        protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $customerId = self::idOrNull($request->getParam('id'));
        $collaboratorId = self::idOrNull($request->getParam('collaboratorId'));

        if ($customerId === null) {
            return $this->response->setError('That customer doesn\'t exist.', 404);
        }

        if ($collaboratorId === null) {
            return $this->response->setError('Send the collaborator as collaboratorId.', 400);
        }

        try {
            $customer = $this->kind->getRecords()->find($customerId);

            if (!$customer instanceof Customer || !$this->reach->reaches($customerId)) {
                return $this->response->setError('That customer doesn\'t exist.', 404);
            }

            if ($customer->isMerged()) {
                return $this->response->setError('This customer was merged into ' . CustomerPresenter::label((int) $customer->getMergedIntoId()) . '. Link that customer instead.', 400);
            }

            if ($this->isLinking()) {
                try {
                    $this->collaborators->find($collaboratorId);
                } catch (RecordNotFoundException $e) {
                    return $this->response->setError('That collaborator doesn\'t exist.', 400);
                }
            }

            $actor = $this->users->getCurrentUser()?->getId();
            $actorId = is_numeric($actor) ? (int) $actor : null;
            $changed = $this->isLinking()
                ? $this->links->link($customerId, $collaboratorId, $actorId)
                : $this->links->unlink($customerId, $collaboratorId, $actorId);

            return $this->response->setJson(['customer' => $this->presenter->present($customer), 'changed' => $changed])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    protected function isLinking(): bool
    {
        return true;
    }

    public function getEndpoint(): string
    {
        return '/customers/{id}/collaborators';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            // Plan gate first: lifetime links belong to Plus, so a lower plan
            // gets a clean 403 before any RBAC evaluation runs. It reads the
            // plan in force rather than the caller's token, which is the only
            // way it also holds on WordPress, where the user carries no plan.
            $this->capabilityMiddleware->forOrganization(Capabilities::CustomerLinking),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Opportunity::class),
        ];
    }
}
