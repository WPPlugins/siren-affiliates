<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Services\CurrencyAmountService;

/**
 * Validates a shown amount against the stored limit of its currency.
 */
class IsCurrencyAmount implements Validation
{
    use AllowsNull;

    protected CurrencyProviderService $currencies;
    /** @var callable(Request): ?string */
    protected $currencyCode;
    protected CurrencyAmountService $amounts;
    protected bool $wrongType = false;
    protected string $maximum = '';
    protected string $code = '';

    /**
     * @param callable(Request): ?string $currencyCode Finds the sale's currency code.
     */
    public function __construct(CurrencyProviderService $currencies, callable $currencyCode, ?CurrencyAmountService $amounts = null)
    {
        $this->currencies = $currencies;
        $this->currencyCode = $currencyCode;
        $this->amounts = $amounts ?? new CurrencyAmountService();
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        return $this->isValueValid($request->getParam($key), $request);
    }

    /**
     * Checks a nested value, such as a sale line amount, in the request's currency.
     *
     * @param mixed $value
     */
    public function isValueValid($value, Request $request): bool
    {
        $number = IsNumberInRange::parse($value);
        $this->wrongType = $number === null;

        $code = ($this->currencyCode)($request);
        $currency = $this->currencies->resolveCurrency(is_string($code) ? $code : null);
        $this->code = (string) $currency->getId();
        $max = $this->amounts->maxStored($currency);
        $this->maximum = $this->amounts->toDecimalString($max, $currency);

        return $number !== null
            && $number >= 0
            && $this->amounts->toStored($value, $currency) <= $max;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        $in = $this->code !== '' ? " for {$this->code}" : '';

        return "$key must be a number from 0 to {$this->maximum}{$in}.";
    }

    /** @return array<string, mixed> */
    public function getContext(): array
    {
        return [
            'requiredType' => 'numeric',
            'minimumValue' => 0,
            'maximumValue' => $this->maximum,
            'currency' => $this->code,
        ];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return $this->wrongType ? 'INVALID_TYPE' : 'VALUE_OUT_OF_RANGE';
    }
}
