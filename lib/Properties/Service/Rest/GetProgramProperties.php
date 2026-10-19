<?php

namespace Siren\Properties\Service\Rest;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Properties\Core\Services\ProgramPropertyService;
use Siren\Memberships\Core\Interfaces\StaffAuthMiddleware;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * Returns the properties a program is eligible to run on.
 *
 * GET /siren/v1/programs/{programId}/properties
 *
 * `propertyIds: null` means the program is unscoped (runs on every property in
 * the org); a list means it runs only on those. Org-scoped via the tenant
 * datastore, so a program from another org resolves to null (no rows visible).
 */
class GetProgramProperties implements Controller, HasMiddleware, HasInterceptors
{
    protected Response $response;
    protected ProgramPropertyService $eligibility;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected StaffAuthMiddleware $staffOnly;

    public function __construct(
        Response                      $response,
        ProgramPropertyService        $eligibility,
        LoggerStrategy                $logger,
        SessionAuthMiddleware         $jwtAuth,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        StaffAuthMiddleware $staffOnly
    ) {
        $this->response = $response;
        $this->eligibility = $eligibility;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->staffOnly = $staffOnly;
    }

    public function getMiddleware(Request $request): array
    {
        // Staff only: a collaborator's portal session has no business here.
        return [$this->jwtAuth, $this->staffOnly];
    }

    public function getResponse(Request $request): Response
    {
        $programId = (int) $request->getParam('programId');

        try {
            $propertyIds = $this->eligibility->eligiblePropertiesFor($programId);
            $this->response->setJson(['propertyIds' => $propertyIds])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong.', 500);
        }

        return $this->response;
    }

    public function getEndpoint(): string
    {
        return '/programs/{programId}/properties';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
