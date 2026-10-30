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
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Inbound\Core\Exceptions\TestSaleRefusedException;
use Siren\Inbound\Service\Services\TestSaleService;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Validations\Core\IsText;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Validations\Core\SaleLineLimits;

/**
 * POST /test-sales — sends a test sale credited to a collaborator.
 *
 * Request body:
 * - collaboratorId: the collaborator whose referral link the sale came through.
 * - value: the sale's amount, stored in the currency's minor units (1000 is $10.00).
 * - currency: optional currency code. The organization's default when left out.
 *
 * The answer is the one the sale endpoint gives: the status, the transaction
 * and its conversions, and a message that says what came of the sale. A sale
 * that cannot be sent is answered 409 with the reason, and nothing is kept.
 *
 * @see TestSaleService
 */
class SendTestSale implements Controller, HasMiddleware, HasValidations, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected TestSaleService $testSales,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        protected ?CurrencyProviderService $currencies = null,
        protected CurrencyAmountService $amounts = new CurrencyAmountService()
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        $collaboratorId = (int) $request->getParam('collaboratorId');
        $value = (int) $request->getParam('value');
        $currency = $request->getParam('currency');
        $currency = is_string($currency) && trim($currency) !== '' ? trim($currency) : null;

        $line = ['value' => $value, 'quantity' => 1] + ($currency === null ? [] : ['units' => $currency]);
        $problem = SaleLineLimits::problemWith(
            [$line],
            $this->currencies === null
                ? null
                : fn(string $units) => $this->amounts->maxStored($this->currencies->resolveCurrency($units))
        );

        if ($problem !== null) {
            return $this->response->setError($problem . ' Nothing was recorded.', 400);
        }

        try {
            $result = $this->testSales->send($collaboratorId, $value, $currency);
        } catch (TestSaleRefusedException $e) {
            return $this->response->setError($e->getMessage() . ' Nothing was recorded.', 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('The test sale could not be recorded. Try again in a moment.', 500);
        }

        return $this->response->setJson($result + ['isTest' => true])->setStatus($result['created'] ? 201 : 200);
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Post;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/test-sales';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Transaction::class),
            new ValidationMiddleware($this),
        ];
    }

    /** @inheritDoc */
    public function getValidations(): array
    {
        return [
            'collaboratorId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            'value' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_MONEY_MINOR)),
            'currency' => (new ValidationSet())
                ->addValidation(fn() => (new IsText(32, 1, true))->nullable()),
        ];
    }
}
