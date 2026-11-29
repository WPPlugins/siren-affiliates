<?php

namespace Siren\Programs\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\MoneyInvitePreview;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Core\Services\MoneyInviteChecks;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;

/**
 * Says how many people saving this program would email an account invite,
 * before the editor saves it.
 *
 * Endpoint: POST /programs/money-invites
 *
 * Body: programId (absent for a new program), units, status, collaboratorGroupId
 * and collaboratorIds, as the save would send them. Answers `{count, more}`.
 *
 * It sits behind the capability of the save it previews: editing a program
 * when the body names one, creating a program when it does not. It writes
 * nothing. A collaborator or group id from another org counts for nothing.
 *
 * @see MoneyInvitePreview
 */
class PreviewProgramMoneyInvites implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected ProgramsServiceConfigurationProvider $config,
        protected MoneyInvitePreview $preview,
        protected CurrencyProviderService $currencies,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        protected CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
    }

    public function getResponse(Request $request): Response
    {
        $programId = IsWholeNumber::parse($request->getParam('programId'));
        $groupId = IsWholeNumber::parse($request->getParam('collaboratorGroupId'));

        try {
            $answer = $this->preview->forProgram(
                $programId,
                (string) ($request->getParam('units') ?? ''),
                (string) $request->getParam('status'),
                $groupId,
                MoneyInviteChecks::ids($request->getParam('collaboratorIds'))
            );
            $this->response->setJson($answer)->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError("Siren couldn't check who this would invite.", 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/money-invites';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(
                IsWholeNumber::parse($request->getParam('programId')) === null ? ActionTypes::Create : ActionTypes::Update,
                Program::class
            ),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * @return array<string, ValidationSet>
     */
    public function getValidations(): array
    {
        return MoneyInviteChecks::draft($this->currencies->getCurrencyIdentifiers()) + [
            'programId' => (new ValidationSet())->addValidation(fn() => (new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER))->nullable()),
        ];
    }
}
