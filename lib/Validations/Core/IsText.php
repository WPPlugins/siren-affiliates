<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;

/**
 * Validates that a request parameter is text of a bounded length.
 *
 * The vendor IsType(String) check accepts every value, so an array or an
 * object reaches code that expects a string and fails with a PHP type error,
 * and a string longer than its column fails in the database. This check
 * rejects both before anything is written.
 *
 * Length is counted in characters, the unit MySQL uses for VARCHAR and CHAR.
 * Pass the limit from the table's own length constant, such as
 * ProgramsTable::NAME_LENGTH, which the column definition reads too, so the
 * limit cannot drift from the column.
 */
class IsText implements Validation
{
    use AllowsNull;

    protected int $min;
    protected int $max;
    protected bool $allowNumbers;
    protected string $failure = 'type';

    /**
     * @param int $max Longest accepted value, in characters.
     * @param int $min Shortest accepted value, in characters, counted after trimming.
     * @param bool $allowNumbers Accept a JSON number and read it as its string form.
     */
    public function __construct(int $max = 255, int $min = 0, bool $allowNumbers = false)
    {
        $this->max = $max;
        $this->min = $min;
        $this->allowNumbers = $allowNumbers;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $value = $request->getParam($key);

        if ($this->allowNumbers && (is_int($value) || is_float($value))) {
            $value = (string) $value;
        }

        if (!is_string($value)) {
            $this->failure = 'type';

            return false;
        }

        if (mb_strlen($value) > $this->max) {
            $this->failure = 'long';

            return false;
        }

        if (mb_strlen(trim($value)) < $this->min) {
            $this->failure = 'short';

            return false;
        }

        return true;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        if ($this->failure === 'long') {
            return "$key must be {$this->max} characters or fewer.";
        }

        if ($this->failure === 'short') {
            return $this->min === 1
                ? "$key must not be empty."
                : "$key must be at least {$this->min} characters.";
        }

        return "$key must be text, got " . ValueDescriber::describe($request->getParam($key)) . '.';
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['requiredType' => 'string', 'minLength' => $this->min, 'maxLength' => $this->max];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return $this->failure === 'type' ? 'INVALID_TYPE' : 'INVALID_LENGTH';
    }
}
