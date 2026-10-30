<?php

namespace Siren\Transactions\Core\Events;

use ArrayObject;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Raised when a program or a distributor has chosen the lines of a
 * transaction whose value it pays a share of.
 *
 * A percentage program pays a share of the lines its transaction compilers
 * choose, and a revenue-pool distributor adds the lines its compilers choose
 * to its pool. Both raise this before they add the lines up, so a listener
 * can look at the lines, or leave some out.
 *
 * When a program's lines include one in a currency the program does not pay
 * in, every platform pays on it at face value and holds the reward for an
 * admin's review, since Siren does not convert currencies
 * ({@see \Siren\Obligations\Engine\Service\Listeners\HoldForeignCurrencyRewards}).
 * Siren Cloud leaves those lines out of a distributor's pool from the orders
 * its own commerce sources record, since a pool's share cannot be held sale
 * by sale.
 *
 * Only the value of the lines is at stake. Programs that pay a fixed amount
 * per product or per order do not raise it.
 *
 * @see \Siren\Incentives\Service\Strategies\SaleTransactionPercentageRewardPoolCalculation
 * @see \Siren\Distributions\Engine\Core\Handlers\AddValueToMetrics
 * @see \Siren\Distributions\Engine\Core\Handlers\SubtractRefundedValueFromMetrics
 */
final class RevenueLinesSelected implements Event
{
    /** A program paying a percentage of the lines. */
    public const PAYER_PROGRAM = 'program';

    /** A distributor adding the lines to its revenue pool. */
    public const PAYER_DISTRIBUTOR = 'distributor';

    /**
     * The lines the payer pays a share of. A listener may leave some out,
     * the way a TransactionCreateRequested listener may change a sale's lines.
     *
     * @var ArrayObject<int, TransactionDetail>
     */
    protected readonly ArrayObject $lines;

    /**
     * @param Transaction $transaction The transaction the lines belong to.
     * @param string $payerType One of the PAYER_ constants.
     * @param int $payerId The program or distributor id.
     * @param string $payerUnits The currency the payer pays in, such as `USD` or a custom currency code.
     * @param TransactionDetail[] $lines The lines the payer's compilers chose.
     * @param bool $reversal True when the lines are being taken back out of a pool after a refund.
     * @param int|null $conversionId The conversion a program is rewarding with the lines. Null for a distributor.
     */
    public function __construct(
        protected readonly Transaction $transaction,
        protected readonly string $payerType,
        protected readonly int $payerId,
        protected readonly string $payerUnits,
        array $lines,
        protected readonly bool $reversal = false,
        protected readonly ?int $conversionId = null
    ) {
        $this->lines = new ArrayObject(array_values($lines));
    }

    public static function getId(): string
    {
        return 'revenue_lines_selected';
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    /**
     * @return string One of the PAYER_ constants.
     */
    public function getPayerType(): string
    {
        return $this->payerType;
    }

    public function getPayerId(): int
    {
        return $this->payerId;
    }

    /**
     * @return string The currency the payer pays in.
     */
    public function getPayerUnits(): string
    {
        return $this->payerUnits;
    }

    public function isReversal(): bool
    {
        return $this->reversal;
    }

    /**
     * The conversion a program is rewarding with the lines, so the reward it
     * issues next can be traced back to them. Null for a distributor.
     */
    public function getConversionId(): ?int
    {
        return $this->conversionId;
    }

    /**
     * @return TransactionDetail[] The lines the payer pays a share of.
     */
    public function getLines(): array
    {
        return $this->lines->getArrayCopy();
    }

    /**
     * Replaces the lines the payer pays a share of.
     *
     * @param TransactionDetail[] $lines
     * @return $this
     */
    public function setLines(array $lines): static
    {
        $this->lines->exchangeArray(array_values($lines));

        return $this;
    }
}
