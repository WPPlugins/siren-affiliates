<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Alias;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundPropertyResolver;
use Siren\Inbound\Service\Services\CouponCodeCatalogService;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;

/**
 * PUT /coupon-codes: binds one integration's coupon code on a Property to a
 * collaborator.
 *
 * Body:
 * - `code`: the code shoppers use, or for Stripe the promotion code's id or
 *   the coupon's id.
 * - `store`: the integration the code belongs to, such as `shopify`,
 *   `stripe`, or a connected WordPress site's `wc`, `edd`, `llms` or `nc`.
 * - `property`: the Property. Optional when only one Property runs the
 *   integration. `propertyId` works too.
 * - `collaboratorId`: who the code credits. The collaborator must be in the
 *   caller's organization.
 * - `replacesCode` and `replacesType`, optional: the row being edited, as the
 *   list names it, when the edit moves the code to another integration,
 *   Property or spelling. That row is freed in the same unit of work.
 *
 * Every integration is bound the same way, as a collaborator alias under
 * `coupon@source:{store}@property:{N}`
 * ({@see \Siren\Engagements\Core\Services\CouponAliasType}). It replaces
 * whoever held that integration's code on that Property. A connected site's
 * coupon panel reads and writes the same row. The same code under another
 * integration or Property is a separate binding and is left as it is. Siren
 * never creates the coupon in the integration.
 *
 * Answers 200 with the code, as {@see ListCouponCodes} lists it.
 */
class SetCouponCode implements Controller, HasMiddleware, HasValidations, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ResolvesCouponProperty;

    public function __construct(
        protected Response $response,
        protected CouponCodeCatalogService $catalog,
        protected CollaboratorDatastore $collaborators,
        protected ReferencedRecordsMiddlewareFactory $references,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected ?InboundPropertyContext $propertyContext = null,
        protected ?InboundPropertyResolver $propertyResolver = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $code = CouponCodeCatalogService::normalize((string) $request->getParam('code'));
        $store = (string) $request->getParam('store');
        $replaces = $this->replaces($request);

        try {
            $propertyId = $this->couponTargetProperty($request, $store);
            $collaboratorId = (int) IsWholeNumber::parse($request->getParam('collaboratorId'));
            $this->catalog->bind($code, $store, $collaboratorId, $propertyId, $replaces);
            $bound = $this->catalog->code($code, $store, $propertyId);
        } catch (DuplicateEntryException $e) {
            return ApiErrorCode::respond($this->response, 'Another request saved this coupon code at the same moment. Load the list and try again.', 409, ApiErrorCode::CODE_HELD);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong while saving the coupon code.', 500);
        }

        if ($bound === null) {
            return $this->response->setError('Something went wrong while saving the coupon code.', 500);
        }

        // The code is saved. The catalog has announced the change, so it
        // shows in the activity of the collaborators and the Property.
        return $this->response->setJson($bound)->setStatus(200);
    }

    /**
     * The row an edit replaces, when the request names one.
     *
     * @return array{code: string, type: string}|null
     * @throws RestException 403 when the row is not a coupon code the person may change.
     */
    protected function replaces(Request $request): ?array
    {
        $code = $request->getParam('replacesCode');
        $type = $request->getParam('replacesType');

        if (!is_string($code) || trim($code) === '' || !is_string($type) || trim($type) === '') {
            return null;
        }

        if (!$this->catalog->isChangeableType(trim($type))) {
            throw new RestException('That is not a coupon code you can change.', ['param' => 'replacesType'], 403);
        }

        return ['code' => trim($code), 'type' => trim($type)];
    }

    public function getEndpoint(): string
    {
        return '/coupon-codes';
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Alias::class),
            new ValidationMiddleware($this),
            // The collaborator must exist in the caller's organization.
            $this->references->forSubject(Alias::class, ['collaboratorId' => $this->collaborators], ['collaboratorId']),
        ];
    }

    public function getValidations(): array
    {
        return [
            'code' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Alias::CODE_LENGTH, 1, true)),
            'store' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsOneOf($this->catalog->storeSlugs())),
            'collaboratorId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1)),
            'replacesCode' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(Alias::CODE_LENGTH, 1, true))->nullable()),
            'replacesType' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(100, 1, true))->nullable()),
        ];
    }
}
