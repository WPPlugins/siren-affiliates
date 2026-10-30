<?php

namespace Siren\WordPress\Extensions\NinjaForms\Factories;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Adapters\FloatToIntPriceAdapter;
use Siren\Commerce\Adapters\StringToIntPriceAdapter;
use Siren\WordPress\Extensions\NinjaForms\Adapters\NinjaFormsFieldIdAdapter;

class SubToTransactionDetailsFactory
{
    protected FloatToIntPriceAdapter $floatPriceAdapter;
    /** Resolves the store currency's definition, which the prices are stored through. */
    protected CurrencyProviderService $currencies;
    protected StringToIntPriceAdapter $stringPriceAdapter;
    protected NinjaFormsFieldIdAdapter $fieldIdAdapter;
    protected LoggerStrategy $logger;

    public function __construct(
        FloatToIntPriceAdapter   $floatPriceAdapter,
        StringToIntPriceAdapter  $stringPriceAdapter,
        NinjaFormsFieldIdAdapter $fieldIdAdapter,
        LoggerStrategy           $logger,
        CurrencyProviderService $currencies
    )
    {
        $this->floatPriceAdapter = $floatPriceAdapter;
        $this->stringPriceAdapter = $stringPriceAdapter;
        $this->fieldIdAdapter = $fieldIdAdapter;
        $this->logger = $logger;
        $this->currencies = $currencies;
    }

    /**
     * Build the transaction details for a Ninja Forms submission.
     *
     * Ninja Forms expresses commerce as a single payment_total on the payment action,
     * not as a structured itemized order (unlike Gravity Forms' GF_Order_Factory). We
     * therefore produce one transaction line item representing that total. The amount is
     * resolved from the action's payment_total setting against the submission's data.
     *
     * @param object $sub The Ninja Forms submission model.
     * @param array<string, mixed> $paymentActionSettings The settings of the form's active payment action.
     * @param string $currency The currency code (e.g. "USD").
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray($sub, array $paymentActionSettings, string $currency = 'USD'): array
    {
        $total = $this->resolvePaymentTotal($sub, $paymentActionSettings);

        // No resolvable amount means there is nothing to attribute.
        if ($total === null || $total === '') {
            return [];
        }

        // Stored through the definition of the currency the form charged in.
        $priceInCents = $this->stringPriceAdapter->toInt((string)$total, $this->currencies->resolveCurrency($currency));

        $formId = $sub->get_form_id();
        $subId = $sub->get_id();
        $name = $sub->get_form_title();
        $externalId = $this->fieldIdAdapter->toString($formId, $subId);

        return [
            [
                'name' => $name,
                'description' => $name,
                'type' => 'product',
                'value' => $priceInCents,
                'quantity' => 1,
                'units' => $currency,
                'externalId' => $externalId,
            ],
        ];
    }

    /**
     * Resolve the payment action's payment_total into a numeric string.
     *
     * Mirrors how Ninja Forms resolves the total: a fixed literal, a calculation result,
     * or a field value. The payment_total_type setting discriminates which.
     *
     * @param object $sub
     * @param array<string, mixed> $settings
     *
     * @return string|null
     */
    protected function resolvePaymentTotal($sub, array $settings): ?string
    {
        $type = $settings['payment_total_type'] ?? null;
        $raw = $settings['payment_total'] ?? null;

        if ($raw === null) {
            return null;
        }

        if ($type === 'calc' && preg_match('/^\{calc:(.+)\}$/', (string)$raw, $matches)) {
            $calculations = $sub->get_extra_value('calculations');
            return $calculations[$matches[1]]['value'] ?? null;
        }

        if ($type === 'field' && preg_match('/^\{field:(.+)\}$/', (string)$raw, $matches)) {
            $value = $sub->get_field_value($matches[1]);
            return ($value !== null && $value !== '') ? (string)$value : null;
        }

        // Fixed amount (or an already-literal value).
        return (string)$raw;
    }
}
