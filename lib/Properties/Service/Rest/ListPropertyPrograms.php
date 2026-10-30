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
use Siren\Memberships\Core\Interfaces\StaffAuthMiddleware;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\Properties\Core\Services\ProgramPropertyService;
use Siren\Users\Core\Interfaces\SessionAuthMiddleware;

/**
 * The org's programs, each with the Properties it runs on and whether it runs
 * on this one.
 *
 * GET /siren/v1/properties/{propertyId}/programs
 *
 * A Property's page lists the programs that run on it, and offers the rest to
 * add. One request answers both, in place of a request per program.
 * `propertyIds: null` means the program runs on every Property. Trashed
 * programs are left out. Programs are listed by name.
 *
 * Staff only. A Property outside the Properties a limited member was granted
 * is not found.
 */
class ListPropertyPrograms implements Controller, HasMiddleware, HasInterceptors
{
    public function __construct(
        protected Response $response,
        protected ProgramDatastore $programs,
        protected ProgramPropertyService $eligibility,
        protected LoggerStrategy $logger,
        protected SessionAuthMiddleware $jwtAuth,
        protected StaffAuthMiddleware $staffOnly,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected ?PropertyContextProvider $scope = null
    ) {
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->jwtAuth, $this->staffOnly];
    }

    public function getResponse(Request $request): Response
    {
        $id = $request->getParam('propertyId');

        if (!is_numeric($id) || (int) $id <= 0) {
            return $this->response->setError('Property not found.', 404);
        }

        $propertyId = (int) $id;
        $reach = $this->scope?->getAccessiblePropertyIds();

        if ($reach !== null && !in_array($propertyId, $reach, true)) {
            return $this->response->setError('Property not found.', 404);
        }

        try {
            $limited = $this->eligibility->limitedPrograms();
            /** @var array<int, mixed> $programs */
            $programs = $this->programs->andWhere(
                [['column' => 'status', 'operator' => '!=', 'value' => 'deleted']],
                null,
                null,
                'name',
                'ASC'
            );

            $rows = [];

            foreach ($programs as $program) {
                if (!$program instanceof Program) {
                    continue;
                }

                $propertyIds = $limited[$program->getId()] ?? null;

                $rows[] = [
                    'id' => $program->getId(),
                    'name' => (string) $program->getName(),
                    'status' => (string) $program->getStatus(),
                    'propertyIds' => $propertyIds,
                    'runsHere' => $propertyIds === null || in_array($propertyId, $propertyIds, true),
                ];
            }

            return $this->response->setJson(['programs' => $rows])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong.', 500);
        }
    }

    public function getEndpoint(): string
    {
        return '/properties/{propertyId}/programs';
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
