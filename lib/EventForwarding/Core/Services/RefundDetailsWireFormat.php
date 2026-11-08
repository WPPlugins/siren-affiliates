<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Commerce\Models\RefundDetails;
use Siren\Commerce\Models\RefundedLine;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;

/**
 * Wire format of a refund's details, inside a forwarded refund event.
 *
 *     {
 *       "reference": "1077",
 *       "amount": 2500,
 *       "cumulative": false,
 *       "source": "wc",
 *       "lines": [ { "lineId": "88", "quantity": 1, "amount": 2000, "sku": "HAT-1" } ]
 *     }
 *
 * Every field may be null or left out. Amounts are whole numbers in minor
 * units of the order's currency. A line names the order line by the store's
 * own id or the product's SKU, never by a Siren line id: a connected site
 * has no lines of its own, so Siren Cloud matches the line on its side.
 *
 * A receiver refuses a key this object does not name, and a connected site can
 * run a newer version than Siren Cloud does, so no key can be added here. How
 * the order ended travels beside the data, see
 * {@see \Siren\EventForwarding\Core\Codecs\RefundTriggeredCodec::encodeOptional()}.
 *
 * @see RefundDetails
 */
class RefundDetailsWireFormat
{
    /** The longest refund id or line id the format carries. */
    public const MAX_REFERENCE_LENGTH = 191;

    /** The most lines one refund carries. */
    public const MAX_LINES = 500;

    /**
     * @return array<string, mixed>
     */
    public function encode(RefundDetails $refund): array
    {
        return [
            'reference' => $refund->getReference(),
            'amount' => $refund->getAmount(),
            'cumulative' => $refund->isCumulative(),
            'source' => $refund->getSource(),
            'lines' => array_map(fn(RefundedLine $line) => [
                'lineId' => $line->getLineId(),
                'quantity' => $line->getQuantity(),
                'amount' => $line->getAmount(),
                'sku' => $line->getSku(),
            ], $refund->getLines()),
        ];
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function decode(WirePayloadReader $reader): RefundDetails
    {
        $reader->refuseUnknown(['reference', 'amount', 'cumulative', 'source', 'lines']);

        $cumulative = $reader->raw('cumulative');

        if ($cumulative !== null && !is_bool($cumulative)) {
            throw $reader->failure('cumulative', 'must be true or false');
        }

        $lines = [];

        if ($reader->has('lines')) {
            foreach ($reader->listOfObjects('lines', self::MAX_LINES) as $line) {
                $line->refuseUnknown(['lineId', 'quantity', 'amount', 'sku']);
                $lines[] = new RefundedLine(
                    $line->nullableIdentifier('lineId', self::MAX_REFERENCE_LENGTH),
                    $line->has('quantity') ? $line->wholeNumber('quantity') : 0,
                    $line->nullableWholeNumber('amount'),
                    null,
                    $line->nullableText('sku', 255)
                );
            }
        }

        return new RefundDetails(
            $reader->nullableIdentifier('reference', self::MAX_REFERENCE_LENGTH),
            $reader->nullableWholeNumber('amount'),
            $lines,
            $cumulative === true,
            $reader->nullableText('source', 64)
        );
    }
}
