<?php

namespace Siren\Validations\Core;

use Closure;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Core\Support\ArrayShape;

/**
 * Validates that a request parameter is a JSON object, and checks its entries.
 *
 * An object arrives as an array with string keys. A list, a string or a
 * number is refused, which the vendor KeysAreAny check does not do: it loops
 * over whatever it is given and raises a PHP warning for a value that cannot
 * be looped over.
 *
 * The optional entry check receives one value and its key and returns a list
 * of failures, each `['field' => 'value', 'message' => '...']`, in the same
 * way as {@see IsListOf}. Failures come back with the key in the field name,
 * such as `incentiveTypeArgs.transactionPercent`.
 */
class IsMap implements Validation
{
    use AllowsNull;

    /** @var string[]|null */
    protected ?array $allowedKeys;
    protected ?Closure $entryCheck;
    protected int $maxEntries;

    /** @var array<int, array{field: string, message: string}> */
    protected array $failures = [];

    /**
     * @param string[]|null $allowedKeys The keys the object may carry, or null for any key.
     * @param (callable(mixed, string): array<int, array{field: string, message: string}>)|null $entryCheck
     */
    public function __construct(?array $allowedKeys = null, ?callable $entryCheck = null, int $maxEntries = 200)
    {
        $this->allowedKeys = $allowedKeys === null ? null : array_map('strval', $allowedKeys);
        $this->entryCheck = $entryCheck === null ? null : Closure::fromCallable($entryCheck);
        $this->maxEntries = $maxEntries;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $this->failures = [];
        $value = $request->getParam($key);

        // An empty JSON object and an empty JSON list both decode to an empty array.
        if (!is_array($value) || ($value !== [] && ArrayShape::isList($value))) {
            $this->failures[] = ['field' => $key, 'message' => "$key must be an object, got " . ValueDescriber::describe($value) . '.'];

            return false;
        }

        if (count($value) > $this->maxEntries) {
            $this->failures[] = ['field' => $key, 'message' => "$key must hold {$this->maxEntries} entries or fewer."];

            return false;
        }

        $entryCheck = $this->entryCheck;

        foreach ($value as $entryKey => $entry) {
            $entryKey = (string) $entryKey;

            if ($this->allowedKeys !== null && !in_array($entryKey, $this->allowedKeys, true)) {
                $this->failures[] = [
                    'field' => "$key.$entryKey",
                    'message' => "$key.$entryKey is not a known entry. Use one of: " . implode(', ', $this->allowedKeys) . '.',
                ];

                continue;
            }

            foreach ($entryCheck === null ? [] : $entryCheck($entry, $entryKey) as $failure) {
                $field = $failure['field'] === '' ? "$key.$entryKey" : "$key.$entryKey." . $failure['field'];
                $this->failures[] = ['field' => $field, 'message' => $field . ' ' . $failure['message'] . '.'];
            }

            if (count($this->failures) >= 20) {
                break;
            }
        }

        return $this->failures === [];
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return implode(' ', array_column($this->failures, 'message'));
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['failures' => $this->failures];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'INVALID_OBJECT';
    }
}
