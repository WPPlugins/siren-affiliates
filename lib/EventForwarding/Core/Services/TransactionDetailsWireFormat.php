<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;

/**
 * How the line items of a sale or renewal travel on the wire.
 *
 * Each line is an object with these fields, the same ones the integrations
 * build today:
 *
 *     {
 *       "name": "Hoodie",                 text, cut to 255 characters
 *       "description": "2 X Product Hoodie", text, cut to 255 characters
 *       "type": "product",                product, subscription, shipping, tax, discount, fee or another type
 *       "value": 2500,                    minor units, may be negative (a discount) or a fraction
 *       "quantity": 2,                    number from 0 to 1,000,000, a fraction is rounded
 *       "units": "USD",                   optional currency code
 *       "externalId": 77,                 optional product id, text or whole number
 *       "attributes": {                   optional
 *         "collaborators": [12],
 *         "categories": ["apparel"],
 *         "sku": "HD-1"
 *       }
 *     }
 *
 * Only these fields are carried. Encoding drops any other field a line
 * holds, and decoding refuses one.
 */
class TransactionDetailsWireFormat
{
    /** The fields a line carries. */
    public const FIELDS = ['name', 'description', 'type', 'value', 'quantity', 'units', 'externalId', 'attributes'];

    /** The most attributes one line may carry. */
    public const MAX_ATTRIBUTES = 50;

    /** The most members one attribute list may hold. */
    public const MAX_ATTRIBUTE_ITEMS = 500;

    public function __construct(protected LoggerStrategy $logger)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $details
     * @return array<int, array<string, mixed>>
     */
    public function encode(array $details): array
    {
        $lines = [];

        foreach (array_values($details) as $detail) {
            $line = [];

            foreach (self::FIELDS as $field) {
                if (array_key_exists($field, $detail)) {
                    $line[$field] = $this->encodeValue($field, $detail[$field]);
                }
            }

            $lines[] = $line;
        }

        return $lines;
    }

    /**
     * Writes a number some integrations hold as text, such as a form's
     * quantity field, as a JSON number.
     *
     * @param mixed $value
     * @return mixed
     */
    protected function encodeValue(string $field, $value)
    {
        if (($field === 'name' || $field === 'description') && is_string($value)) {
            return $this->truncate($value);
        }

        if (($field === 'quantity' || $field === 'value') && is_string($value) && is_numeric($value)) {
            return IsWholeNumber::parse($value) ?? (float) $value;
        }

        return $value;
    }

    /**
     * @return array<int, array<string, mixed>>
     * @throws InvalidEventPayloadException
     */
    public function decode(WirePayloadReader $parent, string $field): array
    {
        $lines = [];

        foreach ($parent->listOfObjects($field, Limits::MAX_LINE_ITEMS) as $line) {
            $lines[] = $this->decodeLine($line);
        }

        return $lines;
    }

    /**
     * @return array<string, mixed>
     * @throws InvalidEventPayloadException
     */
    protected function decodeLine(WirePayloadReader $line): array
    {
        $line->refuseUnknown(self::FIELDS);
        $raw = $line->toArray();
        $decoded = [];

        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $raw)) {
                continue;
            }

            $decoded[$field] = match ($field) {
                'name', 'description' => $this->decodeText($line, $field),
                'type' => $line->text($field, TransactionDetail::TEXT_MAX_LENGTH, 0),
                'value' => $line->number($field, -Limits::MAX_MONEY_MINOR, Limits::MAX_MONEY_MINOR),
                'quantity' => $this->decodeQuantity($line, $field),
                'units' => $line->nullableText($field, TransactionDetail::TEXT_MAX_LENGTH, 0),
                'externalId' => $line->nullableIdentifier($field, TransactionDetail::TEXT_MAX_LENGTH) === null
                    ? null
                    : $raw[$field],
                'attributes' => $this->decodeAttributes($line),
            };
        }

        return $decoded;
    }

    /**
     * Reads a line's name or description. The engine stores up to 255
     * characters, so a longer one is cut to fit rather than refused: a
     * refused line would fail the whole sale on every retry.
     *
     * @throws InvalidEventPayloadException
     */
    protected function decodeText(WirePayloadReader $line, string $field): ?string
    {
        $value = $line->nullableText($field, PHP_INT_MAX, 0);

        return $value === null ? null : $this->truncate($value);
    }

    /**
     * Reads a line's quantity. The engine counts whole units, so a fraction,
     * which some stores allow for goods sold by weight, is rounded and
     * logged.
     *
     * @throws InvalidEventPayloadException
     */
    protected function decodeQuantity(WirePayloadReader $line, string $field): int
    {
        $quantity = $line->number($field, 0, Limits::MAX_QUANTITY);

        if (is_float($quantity)) {
            $rounded = (int) round($quantity);

            if ((float) $rounded !== $quantity) {
                $this->logger->warning('A forwarded line quantity was a fraction and was rounded to a whole number.', [
                    'field' => $line->pathOf($field),
                    'quantity' => $quantity,
                    'rounded' => $rounded,
                ]);
            }

            return $rounded;
        }

        return $quantity;
    }

    protected function truncate(string $value): string
    {
        return mb_substr($value, 0, TransactionDetail::TEXT_MAX_LENGTH);
    }

    /**
     * Attributes are an object of plain values, or lists of plain values.
     *
     * @return array<string, mixed>|null
     * @throws InvalidEventPayloadException
     */
    protected function decodeAttributes(WirePayloadReader $line): ?array
    {
        if (!$line->has('attributes')) {
            return null;
        }

        $attributes = $line->object('attributes');
        $values = $attributes->toArray();

        if (count($values) > self::MAX_ATTRIBUTES) {
            throw $line->failure('attributes', 'must hold ' . self::MAX_ATTRIBUTES . ' entries or fewer');
        }

        foreach ($values as $key => $value) {
            if ($this->isPlain($value)) {
                continue;
            }

            if (is_array($value) && array_is_list($value) && count($value) <= self::MAX_ATTRIBUTE_ITEMS) {
                $plainMembers = array_filter($value, fn($member) => $this->isPlain($member) && $member !== null);

                if (count($plainMembers) === count($value)) {
                    continue;
                }
            }

            throw $attributes->failure(
                (string) $key,
                'must be null, true, false, a number, text of up to ' . TransactionDetail::TEXT_MAX_LENGTH
                . ' characters, or a list of up to ' . self::MAX_ATTRIBUTE_ITEMS . ' of those'
            );
        }

        return $values;
    }

    /**
     * @param mixed $value
     */
    protected function isPlain($value): bool
    {
        if ($value === null || is_bool($value) || is_int($value)) {
            return true;
        }

        if (is_float($value)) {
            return is_finite($value);
        }

        return is_string($value) && mb_strlen($value) <= TransactionDetail::TEXT_MAX_LENGTH;
    }
}
