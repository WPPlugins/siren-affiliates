<?php

namespace Siren\Transactions\Core\Services;

use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Configs\Core\Interfaces\CustomCurrencyLookup;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Which lines of a sale are in a currency a program or a distributor does not
 * pay in.
 *
 * Siren does not convert between currencies. A 10% program that pays in
 * dollars must not read a ¥10,000 line as $10,000. The rule for which lines a
 * payer can read at face value is here, in one place:
 *
 * - A line with no currency counts. It reads as the org's currency.
 * - A line in the payer's own currency counts.
 * - A payer that pays in a custom currency, such as points, pays on lines in
 *   the org's currency, which is what its rate was set against.
 * - A payer whose units name no known currency pays in the org's currency, as
 *   its rewards are issued in it.
 *
 * Every other line is foreign to the payer.
 *
 * @see \Siren\Obligations\Engine\Service\Listeners\HoldForeignCurrencyRewards
 * @see \Siren\Inbound\Service\Listeners\LeaveOutForeignCurrencyLines
 */
class ForeignCurrencyLines
{
    public function __construct(
        protected CurrencyProviderService $currencies,
        protected CustomCurrencyLookup $customCurrencies
    ) {
    }

    /**
     * The currency the payer pays in, upper case. A payer whose units name no
     * known currency pays in the org's currency.
     */
    public function payerCurrency(string $payerUnits): string
    {
        $code = strtoupper(trim($payerUnits));

        if ($code === '' || $this->currencies->getCurrencyFromCode($code) === null) {
            return $this->orgCurrency();
        }

        return $code;
    }

    /**
     * The currencies of the lines the payer cannot read at face value, upper
     * case, each once, in the order the lines name them.
     *
     * @param string $payerUnits The currency the payer pays in, such as `USD` or a custom currency code.
     * @param TransactionDetail[] $lines
     * @return list<string>
     */
    public function foreignCurrencies(string $payerUnits, array $lines): array
    {
        $payerCurrency = $this->payerCurrency($payerUnits);
        $payable = $this->payableCurrency($payerCurrency);
        $foreign = [];

        foreach ($lines as $line) {
            $units = $this->lineCurrency($line);

            if ($units === '' || $units === $payerCurrency || $units === $payable) {
                continue;
            }

            $foreign[$units] = $units;
        }

        return array_values($foreign);
    }

    /**
     * Whether the payer can read this line at face value.
     */
    public function isPayable(string $payerUnits, TransactionDetail $line): bool
    {
        return $this->foreignCurrencies($payerUnits, [$line]) === [];
    }

    /**
     * The org's own currency, upper case, or an empty string when it has none.
     */
    public function orgCurrency(): string
    {
        return strtoupper((string) $this->currencies->getDefaultCurrency()?->getId());
    }

    /**
     * The currency of the lines a payer in this currency reads at face value.
     * A custom currency's rate was set against the org's own currency.
     */
    protected function payableCurrency(string $payerCurrency): string
    {
        if ($payerCurrency !== '' && $this->customCurrencies->find($payerCurrency) !== null) {
            return $this->orgCurrency();
        }

        return $payerCurrency;
    }

    protected function lineCurrency(TransactionDetail $line): string
    {
        return strtoupper(trim($line->getUnits()));
    }
}
