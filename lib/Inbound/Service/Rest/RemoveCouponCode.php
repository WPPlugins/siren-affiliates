<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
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
use Siren\Collaborators\Core\Models\Alias;
use Siren\Inbound\Core\Support\InboundPropertyContext;
use Siren\Inbound\Service\Services\InboundPropertyResolver;
use Siren\Inbound\Service\Services\CouponCodeCatalogService;
use Siren\Validations\Core\IsOneOf;
use Siren\Validations\Core\IsText;

/**
 * DELETE /coupon-codes: frees one coupon code.
 *
 * Query: `code`, and either `store` with an optional `property`, which
 * names an integration's code on a Property as {@see SetCouponCode} binds it,
 * or `type`, the exact type the list names a row with, such as an older
 * `coupon@property:5` or an org-wide `coupon`.
 *
 * Later orders that use the code engage nobody through it. The same code
 * under another integration or Property, and the engagements and earnings it
 * already led to, all stay. Freeing a code nobody holds is not an error. A
 * connected site's coupon panel shows the change.
 *
 * Answers 200 with `{"deleted": true}`.
 */
class RemoveCouponCode implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use ResolvesCouponProperty;

    public function __construct(
        protected Response $response,
        protected CouponCodeCatalogService $catalog,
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
        $code = (string) $request->getParam('code');
        $type = $request->getParam('type');
        $store = $request->getParam('store');

        try {
            if (is_string($type) && trim($type) !== '') {
                if (!$this->catalog->isChangeableType(trim($type))) {
                    throw new RestException('That is not a coupon code you can change.', ['param' => 'type'], 403);
                }

                $this->catalog->unbindType($code, trim($type));
            } elseif (is_string($store) && $store !== '') {
                $this->catalog->unbind($code, $store, $this->couponTargetProperty($request, $store));
            } else {
                throw new RestException('Say which coupon code to remove: send its store, or its type.', ['param' => 'store'], 400);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong while removing the coupon code.', 500);
        }

        // The code is freed. The catalog has announced who lost it, so it
        // shows in their activity and the Property's.
        return $this->response->setJson(['deleted' => true])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/coupon-codes';
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Alias::class),
            new ValidationMiddleware($this),
        ];
    }

    public function getValidations(): array
    {
        return [
            'code' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsText(Alias::CODE_LENGTH, 1, true)),
            'store' => (new ValidationSet())
                ->addValidation(fn() => new IsOneOf($this->catalog->storeSlugs())),
            'type' => (new ValidationSet())
                ->addValidation(fn() => new IsText(100, 1, true)),
        ];
    }
}
