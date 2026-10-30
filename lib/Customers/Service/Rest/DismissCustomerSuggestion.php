<?php

namespace Siren\Customers\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Service\Services\CustomerReach;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Service\Services\MergeSuggestionService;
use Throwable;

/**
 * POST /customers/suggestions/{id}/dismiss: "Not the same person". The pair
 * is never suggested again, whatever later matches it.
 */
class DismissCustomerSuggestion implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersCustomerErrors;

    public function __construct(
        protected Response $response,
        protected MergeSuggestionService $suggestions,
        protected CustomerRecordKind $kind,
        protected CustomerReach $reach,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $id = self::idOrNull($request->getParam('id'));

        if ($id === null) {
            return $this->response->setError('That suggestion doesn\'t exist.', 404);
        }

        try {
            $suggestion = $this->kind->getSuggestions()->find($id);

            if (!$suggestion instanceof MergeSuggestion) {
                return $this->response->setError('That suggestion doesn\'t exist.', 404);
            }

            if (!$this->reach->reaches($suggestion->getRecordId()) || !$this->reach->reaches($suggestion->getOtherRecordId())) {
                return $this->response->setError('That suggestion doesn\'t exist.', 404);
            }

            $row = $this->suggestions->dismiss($this->kind, $id);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['id' => $row->getId(), 'state' => $row->getState()])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/customers/suggestions/{id}/dismiss';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Opportunity::class)];
    }
}
