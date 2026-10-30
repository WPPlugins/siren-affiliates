<?php

namespace Siren\Notes\Engine\Service\Support;

use DateTimeInterface;
use Siren\Commerce\Interfaces\CurrencyProviderService;
use Siren\Commerce\Services\CurrencyAmountService;
use Siren\Notes\Core\Support\NoteDetails;
use Siren\Transactions\Core\Enums\RefundLines;
use Throwable;

/**
 * Puts refund and recalculation facts into the short words a note carries.
 *
 * A note's details are cut at {@see NoteDetails::MAX_VALUE_LENGTH}
 * characters, so a list says how many more it left out instead of being cut
 * mid-word.
 */
class RefundNoteWords
{
    public function __construct(
        protected CurrencyProviderService $currencies,
        protected CurrencyAmountService $amounts
    ) {
    }

    /**
     * An amount as a person reads it, with its currency code, such as `$12.50 USD`.
     */
    public function amount(int $minor, string $units): string
    {
        try {
            $formatted = $this->amounts->format($minor, $this->currencies->resolveCurrency($units));
        } catch (Throwable $e) {
            $formatted = (string) $minor;
        }

        return trim($formatted . ' ' . strtoupper($units));
    }

    /**
     * Obligation or line ids as `#12, #13`, with `and 4 more` when they do not fit.
     *
     * @param array<int|string> $ids
     */
    public function ids(array $ids): string
    {
        return $this->list(array_map(fn($id) => '#' . $id, array_values($ids)));
    }

    /**
     * Names as `Hat x2, Shipping`, with `and 4 more` when they do not fit.
     *
     * @param list<array{refundOfName: string, refundOfType: string, quantity: int}> $lines
     */
    public function lines(array $lines): string
    {
        $words = [];

        foreach ($lines as $line) {
            $name = $line['refundOfName'] !== '' ? $line['refundOfName'] : ucfirst($line['refundOfType']);
            $words[] = $line['quantity'] > 0 ? sprintf('%s x%d', $name, $line['quantity']) : $name;
        }

        return $this->list($words);
    }

    /**
     * Where paid rewards were paid, such as `in payout #66`, or `by hand,
     * outside Siren` for a reward marked complete with no payout.
     *
     * @param array<int|string> $payoutIds The payout of each paid reward, 0 for none.
     */
    public function paidWhere(array $payoutIds): string
    {
        $ids = array_map('intval', $payoutIds);
        $payouts = array_values(array_unique(array_filter($ids, fn(int $id) => $id > 0)));
        $byHand = in_array(0, $ids, true);

        if ($payouts === []) {
            return 'by hand, outside Siren';
        }

        $where = (count($payouts) === 1 ? 'in payout ' : 'in payouts ') . $this->ids($payouts);

        return $byHand ? $where . ' and by hand' : $where;
    }

    public function date(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }

    /**
     * The refund as a note names it, a whole noun phrase such as
     * `refund re_123`. A refund with no id from the platform, or one with an
     * id Siren made up, reads `a refund with no id from the platform`.
     */
    public function refundId(?string $reference): string
    {
        return self::refundPhrase($reference);
    }

    /**
     * @see self::refundId()
     */
    public static function refundPhrase(?string $reference): string
    {
        if ($reference === null || trim($reference) === '' || str_starts_with($reference, RefundLines::GENERATED_ID_PREFIX)) {
            return 'a refund with no id from the platform';
        }

        return mb_substr('refund ' . trim($reference), 0, NoteDetails::MAX_VALUE_LENGTH);
    }

    /**
     * @param list<string> $words
     */
    protected function list(array $words): string
    {
        $count = count($words);

        for ($shown = $count; $shown > 0; $shown--) {
            $text = implode(', ', array_slice($words, 0, $shown));

            if ($shown < $count) {
                $text .= sprintf(' and %d more', $count - $shown);
            }

            if (mb_strlen($text) <= NoteDetails::MAX_VALUE_LENGTH) {
                return $text;
            }
        }

        return $count === 0 ? '' : sprintf('%d lines', $count);
    }
}
