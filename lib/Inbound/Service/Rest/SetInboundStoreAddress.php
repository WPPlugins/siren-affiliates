<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Configs\Core\Enums\FeatureFlag;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\Configs\Service\Middleware\RequiresFeatureFlag;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Http\Core\Exceptions\UnsafeUrlException;
use Siren\Http\Core\Services\OutboundUrlGuard;
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Inbound\Core\Interfaces\ReportsDeliveries;
use Siren\Inbound\Core\Models\InboundConnection;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundConnectionService;
use Siren\Inbound\Service\Services\InboundPropertyResolver;
use Siren\Inbound\Service\Services\InboundSourceProviderService;
use Siren\Inbound\Service\Services\InboundStoreIdentityService;
use Siren\Properties\Core\Datastores\Property\Interfaces\PropertyDatastore;
use Siren\Properties\Core\Models\Property;
use Siren\Properties\Core\Services\PropertyService;
use Siren\Validations\Core\IsText;

/**
 * PUT /inbound/{sourceSlug}/store — saves the store's address on the
 * connection's Property, and says which store it is.
 *
 * Body: { address }
 *
 * For a source whose stores have their own addresses and names
 * ({@see ReportsDeliveries::storeIdentity()}), such as Shopify. Setup must
 * have started, since the connection is what names the Property. The address
 * is cut down to its scheme and host and saved as the Property's site
 * address, so collaborators' referral links have a base. Then Siren reads
 * the store's handle from the address, or from its home page for a store on
 * its own domain, and says whether the store sits behind a password page.
 * The handle builds links into the store's admin. When the page cannot be
 * read, the address is still saved, and the answer says why.
 *
 * Answers `{ siteUrl, handle, passwordProtected, checked, problem }`.
 *
 * Behind the `onboarding_wizard` flag, since only the wizard's connect step
 * calls it. While the flag is off for the org, the route answers 404.
 */
class SetInboundStoreAddress implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ResolvesInboundProperty;

    protected CurrentContextResolverStrategy $currentContextResolver;

    public function __construct(
        protected Response                      $response,
        protected InboundSourceProviderService  $sources,
        protected InboundConnectionService      $connections,
        protected PropertyDatastore             $properties,
        protected PropertyService               $propertyService,
        protected OutboundUrlGuard              $guard,
        protected InboundStoreIdentityService   $identities,
        protected FeatureFlags                  $flags,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        protected ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        protected ?InboundPropertyContext       $propertyContext = null,
        protected ?InboundPropertyResolver      $propertyResolver = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        $slug = (string) $request->getParam('sourceSlug');
        $strategy = $this->sources->get($slug);
        $identity = $strategy instanceof ReportsDeliveries ? $strategy->storeIdentity() : null;

        if ($identity === null) {
            return $this->response->setError('This integration has no store address to save.', 404);
        }

        $address = InboundStoreIdentityService::normalizeAddress((string) $request->getParam('address'));

        if ($address === null) {
            return $this->response->setError('Enter your store address, such as your-store.com.', 400);
        }

        try {
            $this->guard->assertAcceptable($address);
        } catch (UnsafeUrlException $e) {
            return $this->response->setError($e->getMessage(), 400);
        }

        $this->useRequestedProperty($request);

        try {
            $connection = $this->connections->viewConnection($slug);
        } catch (PropertyRequiredException $e) {
            throw $this->propertyChoiceRequired($e);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Failed to load the inbound connection.', [], 500);
        }

        $propertyId = $connection?->getPropertyId();

        if ($propertyId === null) {
            return $this->response->setError('Start setting up the integration first.', 409);
        }

        try {
            $property = $this->properties->find($propertyId);

            if (!$property instanceof Property) {
                return $this->response->setError('Property not found.', 404);
            }

            $this->propertyService->update($propertyId, $property->getName(), $address, $property->getStatus());
        } catch (RecordNotFoundException) {
            return $this->response->setError('Property not found.', 404);
        } catch (DatastoreErrorException $e) {
            throw new RestException('Could not save the store address.', [], 500);
        }

        return $this->response->setJson(['siteUrl' => $address] + $this->identities->identify($identity, $address))->setStatus(200);
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Put;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/inbound/{sourceSlug}/store';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, InboundConnection::class),
            new RequiresFeatureFlag($this->flags, FeatureFlag::ONBOARDING_WIZARD),
            new ValidationMiddleware($this),
        ];
    }

    /** @inheritDoc */
    public function getValidations(): array
    {
        return [
            'address' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsText(OutboundUrlGuard::MAX_URL_LENGTH)),
        ];
    }

    /** @inheritDoc */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor];
    }
}
