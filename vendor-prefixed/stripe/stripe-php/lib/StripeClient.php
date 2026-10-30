<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 30-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Stripe;

/**
 * Client used to send requests to Stripe's API.
 *
 * @property \Siren\Vendor\Stripe\Service\OAuthService $oauth
 * // The beginning of the section generated from our OpenAPI spec
 * @property \Siren\Vendor\Stripe\Service\AccountLinkService $accountLinks
 * @property \Siren\Vendor\Stripe\Service\AccountService $accounts
 * @property \Siren\Vendor\Stripe\Service\AccountSessionService $accountSessions
 * @property \Siren\Vendor\Stripe\Service\ApplePayDomainService $applePayDomains
 * @property \Siren\Vendor\Stripe\Service\ApplicationFeeService $applicationFees
 * @property \Siren\Vendor\Stripe\Service\Apps\AppsServiceFactory $apps
 * @property \Siren\Vendor\Stripe\Service\BalanceService $balance
 * @property \Siren\Vendor\Stripe\Service\BalanceTransactionService $balanceTransactions
 * @property \Siren\Vendor\Stripe\Service\Billing\BillingServiceFactory $billing
 * @property \Siren\Vendor\Stripe\Service\BillingPortal\BillingPortalServiceFactory $billingPortal
 * @property \Siren\Vendor\Stripe\Service\ChargeService $charges
 * @property \Siren\Vendor\Stripe\Service\Checkout\CheckoutServiceFactory $checkout
 * @property \Siren\Vendor\Stripe\Service\Climate\ClimateServiceFactory $climate
 * @property \Siren\Vendor\Stripe\Service\ConfirmationTokenService $confirmationTokens
 * @property \Siren\Vendor\Stripe\Service\CountrySpecService $countrySpecs
 * @property \Siren\Vendor\Stripe\Service\CouponService $coupons
 * @property \Siren\Vendor\Stripe\Service\CreditNoteService $creditNotes
 * @property \Siren\Vendor\Stripe\Service\CustomerService $customers
 * @property \Siren\Vendor\Stripe\Service\CustomerSessionService $customerSessions
 * @property \Siren\Vendor\Stripe\Service\DisputeService $disputes
 * @property \Siren\Vendor\Stripe\Service\Entitlements\EntitlementsServiceFactory $entitlements
 * @property \Siren\Vendor\Stripe\Service\EphemeralKeyService $ephemeralKeys
 * @property \Siren\Vendor\Stripe\Service\EventService $events
 * @property \Siren\Vendor\Stripe\Service\ExchangeRateService $exchangeRates
 * @property \Siren\Vendor\Stripe\Service\FileLinkService $fileLinks
 * @property \Siren\Vendor\Stripe\Service\FileService $files
 * @property \Siren\Vendor\Stripe\Service\FinancialConnections\FinancialConnectionsServiceFactory $financialConnections
 * @property \Siren\Vendor\Stripe\Service\Forwarding\ForwardingServiceFactory $forwarding
 * @property \Siren\Vendor\Stripe\Service\Identity\IdentityServiceFactory $identity
 * @property \Siren\Vendor\Stripe\Service\InvoiceItemService $invoiceItems
 * @property \Siren\Vendor\Stripe\Service\InvoiceRenderingTemplateService $invoiceRenderingTemplates
 * @property \Siren\Vendor\Stripe\Service\InvoiceService $invoices
 * @property \Siren\Vendor\Stripe\Service\Issuing\IssuingServiceFactory $issuing
 * @property \Siren\Vendor\Stripe\Service\MandateService $mandates
 * @property \Siren\Vendor\Stripe\Service\PaymentIntentService $paymentIntents
 * @property \Siren\Vendor\Stripe\Service\PaymentLinkService $paymentLinks
 * @property \Siren\Vendor\Stripe\Service\PaymentMethodConfigurationService $paymentMethodConfigurations
 * @property \Siren\Vendor\Stripe\Service\PaymentMethodDomainService $paymentMethodDomains
 * @property \Siren\Vendor\Stripe\Service\PaymentMethodService $paymentMethods
 * @property \Siren\Vendor\Stripe\Service\PayoutService $payouts
 * @property \Siren\Vendor\Stripe\Service\PlanService $plans
 * @property \Siren\Vendor\Stripe\Service\PriceService $prices
 * @property \Siren\Vendor\Stripe\Service\ProductService $products
 * @property \Siren\Vendor\Stripe\Service\PromotionCodeService $promotionCodes
 * @property \Siren\Vendor\Stripe\Service\QuoteService $quotes
 * @property \Siren\Vendor\Stripe\Service\Radar\RadarServiceFactory $radar
 * @property \Siren\Vendor\Stripe\Service\RefundService $refunds
 * @property \Siren\Vendor\Stripe\Service\Reporting\ReportingServiceFactory $reporting
 * @property \Siren\Vendor\Stripe\Service\ReviewService $reviews
 * @property \Siren\Vendor\Stripe\Service\SetupAttemptService $setupAttempts
 * @property \Siren\Vendor\Stripe\Service\SetupIntentService $setupIntents
 * @property \Siren\Vendor\Stripe\Service\ShippingRateService $shippingRates
 * @property \Siren\Vendor\Stripe\Service\Sigma\SigmaServiceFactory $sigma
 * @property \Siren\Vendor\Stripe\Service\SourceService $sources
 * @property \Siren\Vendor\Stripe\Service\SubscriptionItemService $subscriptionItems
 * @property \Siren\Vendor\Stripe\Service\SubscriptionService $subscriptions
 * @property \Siren\Vendor\Stripe\Service\SubscriptionScheduleService $subscriptionSchedules
 * @property \Siren\Vendor\Stripe\Service\Tax\TaxServiceFactory $tax
 * @property \Siren\Vendor\Stripe\Service\TaxCodeService $taxCodes
 * @property \Siren\Vendor\Stripe\Service\TaxIdService $taxIds
 * @property \Siren\Vendor\Stripe\Service\TaxRateService $taxRates
 * @property \Siren\Vendor\Stripe\Service\Terminal\TerminalServiceFactory $terminal
 * @property \Siren\Vendor\Stripe\Service\TestHelpers\TestHelpersServiceFactory $testHelpers
 * @property \Siren\Vendor\Stripe\Service\TokenService $tokens
 * @property \Siren\Vendor\Stripe\Service\TopupService $topups
 * @property \Siren\Vendor\Stripe\Service\TransferService $transfers
 * @property \Siren\Vendor\Stripe\Service\Treasury\TreasuryServiceFactory $treasury
 * @property \Siren\Vendor\Stripe\Service\V2\V2ServiceFactory $v2
 * @property \Siren\Vendor\Stripe\Service\WebhookEndpointService $webhookEndpoints
 * // The end of the section generated from our OpenAPI spec
 */
class StripeClient extends BaseStripeClient
{
    /**
     * @var \Siren\Vendor\Stripe\Service\CoreServiceFactory
     */
    private $coreServiceFactory;

    public function __get($name)
    {
        return $this->getService($name);
    }

    public function getService($name)
    {
        if (null === $this->coreServiceFactory) {
            $this->coreServiceFactory = new \Siren\Vendor\Stripe\Service\CoreServiceFactory($this);
        }

        return $this->coreServiceFactory->getService($name);
    }
}
