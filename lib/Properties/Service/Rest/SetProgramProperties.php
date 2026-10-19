<?php

namespace Siren\Properties\Service\Rest;

use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Memberships\Core\Interfaces\AdminAuthMiddleware;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Properties\Core\Services\ProgramPropertyService;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * Sets the properties a program is eligible to run on (replaces the set).
 *
 * PUT /siren/v1/programs/{programId}/properties  { propertyIds: number[] }
 *
 * An empty array clears the scope (runs everywhere). Every id is validated to
 * belong to the current org, so a program can't be scoped onto another org's
 * property. Admin-only: program eligibility is org configuration.
 */
class SetProgramProperties implements Controller, HasMiddleware, HasInterceptors
{
    protected Response $response;
    protected ProgramPropertyService $eligibility;
    protected PropertyService $properties;
    protected LoggerStrategy $logger;
    protected SessionAuthMiddleware $jwtAuth;
    protected AdminAuthMiddleware $requiresAdmin;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected ProgramDatastore $programs;

    public function __construct(
        Response                      $response,
        ProgramPropertyService        $eligibility,
        PropertyService               $properties,
        LoggerStrategy                $logger,
        SessionAuthMiddleware         $jwtAuth,
        AdminAuthMiddleware           $requiresAdmin,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        ProgramDatastore $programs
    ) {
        $this->references = $references;
        $this->programs = $programs;
        $this->response = $response;
        $this->eligibility = $eligibility;
        $this->properties = $properties;
        $this->logger = $logger;
        $this->jwtAuth = $jwtAuth;
        $this->requiresAdmin = $requiresAdmin;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->jwtAuth,
            $this->requiresAdmin,
            // The program must exist in the caller's organization.
            $this->references->forSubject(Program::class, ['programId' => $this->programs], ['programId']),
        ];
    }

    public function getResponse(Request $request): Response
    {
        $programId = (int) $request->getParam('programId');
        $raw = $request->getParam('propertyIds');

        if (!is_array($raw)) {
            $this->response->setError('propertyIds must be an array.', 400);
            return $this->response;
        }

        $propertyIds = [];
        foreach ($raw as $value) {
            if (!is_numeric($value) || (int) $value <= 0) {
                $this->response->setError('Each propertyId must be a positive integer.', 400);
                return $this->response;
            }
            $propertyIds[] = (int) $value;
        }

        try {
            foreach (array_unique($propertyIds) as $propertyId) {
                if (!$this->properties->belongsToCurrentOrg($propertyId)) {
                    $this->response->setError('One or more properties do not belong to this organization.', 400);
                    return $this->response;
                }
            }

            $this->eligibility->setFor($programId, $propertyIds);
            $this->response->setJson([
                'propertyIds' => $this->eligibility->eligiblePropertiesFor($programId),
            ])->setStatus(200);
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
        return Method::Put;
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
