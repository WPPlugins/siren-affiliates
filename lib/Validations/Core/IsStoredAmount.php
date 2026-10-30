<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Services\CurrencyAmountService;

/**
 * Validates that a request parameter is a stored amount inside the limit for
 * its currency.
 *
 * A stored amount is a whole number, and the currency says what one is worth:
 * cents for USD, whole units for a points currency. The limit is the same
 * number of whole units in every currency (just under one billion), so the
 * largest stored amount differs by currency: 99,999,999,999 for USD and
 * 999,999,999 for points. {@see CurrencyAmountService::maxStored()} does that
 * sum, and this validation asks it rather than assume cents.
 *
 * The currency is named by another part of the request, or by the record
 * being changed, so the caller passes a function that finds its code. A code
 * nobody registered, and a missing one, are read as
 * {@see CurrencyProviderService::resolveCurrency()} reads them.
 */
class IsStoredAmount implements Validation
{
    use AllowsNull;

    protected CurrencyProviderService $currencies;
    /** @var callable(Request): ?string */
    protected $currencyCode;
    protected int $minimum;
    protected bool $signed;
    protected CurrencyAmountService $amounts;
    protected bool $wrongType = false;
    protected int $max = Limits::MAX_MONEY_MINOR;
    protected string $code = '';

    /**
     * @param CurrencyProviderService $currencies The currency registry.
     * @param callable(Request): ?string $currencyCode Finds the code of the currency the amount is in.
     * @param int $minimum The smallest amount accepted. Ignored when the amount may be negative.
     * @param bool $signed Whether a negative amount is accepted, down to minus the limit.
     */
    public function __construct(CurrencyProviderService $currencies, callable $currencyCode, int $minimum = 0, bool $signed = false)
    {
        $this->currencies = $currencies;
        $this->currencyCode = $currencyCode;
        $this->minimum = $minimum;
        $this->signed = $signed;
        $this->amounts = new CurrencyAmountService();
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $code = ($this->currencyCode)($request);
        $currency = $this->currencies->resolveCurrency(is_string($code) ? $code : null);
        $this->code = (string) $currency->getId();
        $this->max = $this->amounts->maxStored($currency);

        $number = IsWholeNumber::parse($request->getParam($key));
        $this->wrongType = $number === null;

        return $number !== null && $number >= $this->lowest() && $number <= $this->max;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        $in = $this->code !== '' ? " for {$this->code}" : '';

        return "$key must be a whole number from {$this->lowest()} to {$this->max}{$in}.";
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return [
            'requiredType' => 'integer',
            'minimumValue' => $this->lowest(),
            'maximumValue' => $this->max,
            'currency' => $this->code,
        ];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return $this->wrongType ? 'INVALID_TYPE' : 'VALUE_OUT_OF_RANGE';
    }

    protected function lowest(): int
    {
        return $this->signed ? -$this->max : $this->minimum;
    }
}
