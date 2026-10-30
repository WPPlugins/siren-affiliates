<?php

namespace Siren\Commerce\Models;

use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleStringIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleStringIdentity;

/**
 * A currency and the rules for reading its amounts.
 *
 * Every amount is stored as an integer. The currency says what one integer is
 * worth: a stored amount is the shown amount times ten to the power of the
 * scale. USD has scale 2, so 500 is $5.00. A points currency has scale 0, so
 * 500 is 500 points.
 *
 * Decimal places is how many digits a person sees and types. It can be lower
 * than the scale: JPY amounts are stored in hundredths, like every other real
 * currency in Siren, and shown as whole yen.
 *
 * @see \Siren\Commerce\Services\CurrencyAmountService for every conversion.
 * @see docs/architecture/currency-formatting.md
 */
class Currency implements DataModel, HasSingleStringIdentity
{
    use WithSingleStringIdentity;

    /** Real money, or a custom currency a payment processor backs. */
    public const TYPE_MONETARY = 'monetary';

    /** A ledger unit an org defined, such as points or store credit. */
    public const TYPE_INTERNAL = 'internal';

    /** The scale every real currency in Siren is stored with. */
    public const DEFAULT_SCALE = 2;

    /** The largest scale a currency may declare. */
    public const MAX_SCALE = 8;

    protected string $symbol;
    protected string $position;

    // The defaults below are what a currency meant before it carried a
    // definition. They keep a copy restored from an older cache readable.
    protected string $name = '';
    protected int $scale = self::DEFAULT_SCALE;
    protected int $decimalPlaces = self::DEFAULT_SCALE;
    protected string $type = self::TYPE_MONETARY;

    /**
     * @param string $id The currency code, such as 'USD'.
     * @param string $symbol The symbol, such as '$'.
     * @param string $position Where the symbol sits: 'before' or 'after'.
     * @param string|null $name The name a person reads, such as 'US Dollar'. Null means the code.
     * @param int $scale Digits of a stored amount that sit after the decimal point.
     * @param int|null $decimalPlaces Digits shown and typed. Null means the scale.
     * @param string $type self::TYPE_MONETARY or self::TYPE_INTERNAL.
     */
    public function __construct(
        string $id,
        string $symbol,
        string $position = 'before',
        ?string $name = null,
        int $scale = self::DEFAULT_SCALE,
        ?int $decimalPlaces = null,
        string $type = self::TYPE_MONETARY
    ) {
        if ($scale < 0 || $scale > self::MAX_SCALE) {
            throw new InvalidArgumentException(\esc_html('A currency scale must be between 0 and ' . self::MAX_SCALE . '.'));
        }

        $decimalPlaces = $decimalPlaces ?? $scale;

        if ($decimalPlaces < 0 || $decimalPlaces > $scale) {
            throw new InvalidArgumentException('A currency cannot show more decimal places than its scale stores.');
        }

        $this->id = $id;
        $this->symbol = $symbol;
        $this->position = $position === 'after' ? 'after' : 'before';
        $this->name = ($name === null || trim($name) === '') ? $id : $name;
        $this->scale = $scale;
        $this->decimalPlaces = $decimalPlaces;
        $this->type = $type === self::TYPE_INTERNAL ? self::TYPE_INTERNAL : self::TYPE_MONETARY;
    }

    /**
     * Where the symbol sits beside the number.
     *
     * @return string 'before' or 'after'.
     */
    public function getPosition(): string
    {
        return $this->position;
    }

    /**
     * Returns the currency symbol.
     *
     * @return string The currency symbol (e.g., '$', '€', '£').
     */
    public function getSymbol(): string
    {
        return $this->symbol;
    }

    /**
     * The name a person reads, such as 'US Dollar'. The code when none was given.
     */
    public function getName(): string
    {
        return $this->name === '' ? (string) $this->id : $this->name;
    }

    /**
     * Digits of a stored amount that sit after the decimal point.
     */
    public function getScale(): int
    {
        return $this->scale;
    }

    /**
     * Digits a person sees and types. Never more than the scale.
     */
    public function getDecimalPlaces(): int
    {
        return $this->decimalPlaces;
    }

    /**
     * @return string self::TYPE_MONETARY or self::TYPE_INTERNAL.
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Whether an amount in this currency is money, as opposed to a ledger
     * unit such as points.
     */
    public function isMoney(): bool
    {
        return $this->type === self::TYPE_MONETARY;
    }
}
