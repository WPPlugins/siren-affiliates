<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;

/**
 * Reads typed values out of a decoded JSON object and refuses the wrong shape.
 *
 * Every codec reads its payload through this, so a field that is missing or
 * has the wrong type fails the same way everywhere: with an
 * {@see InvalidEventPayloadException} that names the full path of the field,
 * such as `data.transaction.id`. Reading stops at the first failure.
 */
final class WirePayloadReader
{
    /**
     * @param array<string, mixed> $data
     * @param string $path The path of this object, such as `data` or `data.transaction`.
     */
    public function __construct(protected array $data, protected string $path = 'data')
    {
    }

    /**
     * Reads an object out of a value that should be one.
     *
     * @param mixed $value
     * @throws InvalidEventPayloadException When the value is not an object.
     */
    public static function fromValue($value, string $path): self
    {
        if (!self::isObject($value)) {
            throw new InvalidEventPayloadException(\esc_html($path), "$path must be an object.");
        }

        /** @var array<string, mixed> $value */
        return new self($value, $path);
    }

    /**
     * Whether a decoded JSON value is an object. An empty object and an empty
     * list both decode to an empty array, so an empty array counts.
     *
     * @param mixed $value
     */
    public static function isObject($value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    /**
     * The path of this object, such as `data.transaction`.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * The path of a field inside this object.
     */
    public function pathOf(string $field): string
    {
        return $this->path . '.' . $field;
    }

    public function has(string $field): bool
    {
        return array_key_exists($field, $this->data) && $this->data[$field] !== null;
    }

    /**
     * @return mixed The raw value, or null when it is absent.
     */
    public function raw(string $field)
    {
        return $this->data[$field] ?? null;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function wholeNumber(string $field, int $min = 0, int $max = Limits::MAX_SAFE_INTEGER): int
    {
        $number = IsWholeNumber::parse($this->raw($field));

        if ($number === null || $number < $min || $number > $max) {
            throw $this->failure($field, "must be a whole number from $min to $max");
        }

        return $number;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function nullableWholeNumber(string $field, int $min = 0, int $max = Limits::MAX_SAFE_INTEGER): ?int
    {
        return $this->has($field) ? $this->wholeNumber($field, $min, $max) : null;
    }

    /**
     * Reads a JSON number, keeping a whole number as an int and a fraction as
     * a float, so the value that arrives is the value that was sent.
     *
     * @return int|float
     * @throws InvalidEventPayloadException
     */
    public function number(string $field, float $min, float $max)
    {
        $value = $this->raw($field);

        if (!(is_int($value) || (is_float($value) && is_finite($value))) || $value < $min || $value > $max) {
            throw $this->failure($field, "must be a number from $min to $max");
        }

        return $value;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function text(string $field, int $maxLength = 255, int $minLength = 1): string
    {
        $value = $this->raw($field);

        if (!is_string($value) || mb_strlen($value) < $minLength || mb_strlen($value) > $maxLength) {
            throw $this->failure($field, "must be text of $minLength to $maxLength characters");
        }

        return $value;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function nullableText(string $field, int $maxLength = 255, int $minLength = 1): ?string
    {
        return $this->has($field) ? $this->text($field, $maxLength, $minLength) : null;
    }

    /**
     * Reads an identifier that a platform may write as text or as a number,
     * such as an order id, and returns it as text.
     *
     * @throws InvalidEventPayloadException
     */
    public function identifier(string $field, int $maxLength): string
    {
        $value = $this->raw($field);

        if (is_int($value)) {
            $value = (string) $value;
        }

        if (!is_string($value) || $value === '' || mb_strlen($value) > $maxLength) {
            throw $this->failure($field, "must be text or a whole number of 1 to $maxLength characters");
        }

        return $value;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function nullableIdentifier(string $field, int $maxLength): ?string
    {
        return $this->has($field) ? $this->identifier($field, $maxLength) : null;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function object(string $field): self
    {
        if (!$this->has($field)) {
            throw $this->failure($field, 'is required and must be an object');
        }

        return self::fromValue($this->raw($field), $this->pathOf($field));
    }

    /**
     * @throws InvalidEventPayloadException
     */
    public function nullableObject(string $field): ?self
    {
        return $this->has($field) ? $this->object($field) : null;
    }

    /**
     * Reads a list and returns its members untouched.
     *
     * @return array<int, mixed>
     * @throws InvalidEventPayloadException
     */
    public function list(string $field, int $maxItems): array
    {
        $value = $this->raw($field);

        if (!is_array($value) || !array_is_list($value)) {
            throw $this->failure($field, 'must be a list');
        }

        if (count($value) > $maxItems) {
            throw $this->failure($field, "must hold $maxItems items or fewer");
        }

        return $value;
    }

    /**
     * Reads a list of objects, one reader per member.
     *
     * @return self[]
     * @throws InvalidEventPayloadException
     */
    public function listOfObjects(string $field, int $maxItems): array
    {
        $readers = [];

        foreach ($this->list($field, $maxItems) as $position => $member) {
            $readers[] = self::fromValue($member, $this->pathOf($field) . '.' . $position);
        }

        return $readers;
    }

    /**
     * Refuses any field this object carries that the wire format does not name.
     *
     * @param string[] $known
     * @throws InvalidEventPayloadException
     */
    public function refuseUnknown(array $known): void
    {
        foreach (array_keys($this->data) as $field) {
            if (!in_array((string) $field, $known, true)) {
                throw $this->failure((string) $field, 'is not part of this wire format. Use only: ' . implode(', ', $known));
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * Builds the failure for a field of this object.
     */
    public function failure(string $field, string $message): InvalidEventPayloadException
    {
        $path = $this->pathOf($field);

        return new InvalidEventPayloadException($path, "$path $message.");
    }
}
