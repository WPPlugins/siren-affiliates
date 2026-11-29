<?php

namespace Siren\Validations\Core;

use Closure;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Core\Support\ArrayShape;

/**
 * Validates that a request parameter is a list, and checks each member.
 *
 * The member check is a callable that receives one member and its position
 * and returns a list of failures, each `['field' => 'quantity', 'message' =>
 * '...']`. An empty list means the member is fine. Failures come back with
 * the member's position in the field name, for example `items.2.quantity`,
 * so a caller can tell which line of an order was refused.
 *
 * The failures are also listed under `failures` in the validation context,
 * one entry per field.
 */
class IsListOf implements Validation
{
    use AllowsNull;

    protected ?Closure $memberCheck;
    protected ?Closure $listCheck = null;
    protected int $maxItems;
    protected int $minItems;

    /** @var array<int, array{field: string, message: string}> */
    protected array $failures = [];

    /**
     * @param (callable(mixed, int, Request): array<int, array{field: string, message: string}>)|null $memberCheck
     */
    public function __construct(?callable $memberCheck = null, int $maxItems = 1000, int $minItems = 0)
    {
        $this->memberCheck = $memberCheck === null ? null : Closure::fromCallable($memberCheck);
        $this->maxItems = $maxItems;
        $this->minItems = $minItems;
    }

    /**
     * Adds a check that runs on the whole list once every member has passed.
     *
     * @param callable(array<int, mixed>, Request): ?string $listCheck Returns a message, or null when the list is fine.
     * @return $this
     */
    public function withListCheck(callable $listCheck): self
    {
        $this->listCheck = Closure::fromCallable($listCheck);

        return $this;
    }

    /**
     * A member check for a list of record ids: each must be a positive whole number.
     */
    public static function ofIds(int $maxItems = 1000): self
    {
        return new self(
            fn($member) => (IsWholeNumber::parse($member) ?? 0) > 0
                ? []
                : [['field' => '', 'message' => 'must be a positive whole number']],
            $maxItems
        );
    }

    /**
     * A member check for a list of short strings.
     */
    public static function ofText(int $maxLength = 255, int $maxItems = 1000): self
    {
        return new self(
            fn($member) => is_string($member) && $member !== '' && mb_strlen($member) <= $maxLength
                ? []
                : [['field' => '', 'message' => "must be text of $maxLength characters or fewer"]],
            $maxItems
        );
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $this->failures = [];
        $value = $request->getParam($key);

        if (!is_array($value) || !ArrayShape::isList($value)) {
            $this->failures[] = ['field' => $key, 'message' => "$key must be a list, got " . ValueDescriber::describe($value) . '.'];

            return false;
        }

        if (count($value) > $this->maxItems) {
            $this->failures[] = ['field' => $key, 'message' => "$key must hold {$this->maxItems} entries or fewer."];

            return false;
        }

        if (count($value) < $this->minItems) {
            $this->failures[] = ['field' => $key, 'message' => "$key must hold at least {$this->minItems} " . ($this->minItems === 1 ? 'entry.' : 'entries.')];

            return false;
        }

        $memberCheck = $this->memberCheck;

        foreach ($value as $position => $member) {
            if ($memberCheck === null) {
                break;
            }

            foreach ($memberCheck($member, $position, $request) as $failure) {
                $field = $failure['field'] === '' ? "$key.$position" : "$key.$position." . $failure['field'];
                $this->failures[] = ['field' => $field, 'message' => $field . ' ' . $failure['message'] . '.'];

                // A list of a thousand bad lines does not need a thousand messages.
                if (count($this->failures) >= 20) {
                    return false;
                }
            }
        }

        if ($this->failures === [] && $this->listCheck !== null) {
            $message = ($this->listCheck)($value, $request);

            if ($message !== null) {
                $this->failures[] = ['field' => $key, 'message' => "$key $message."];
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
        return 'INVALID_LIST';
    }
}
