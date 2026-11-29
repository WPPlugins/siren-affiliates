<?php

namespace Siren\Validations\Core;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Validation;
use Siren\Core\Support\ArrayShape;

/**
 * Validates a schedule: a list of date modifiers, such as
 * `["first day of next month"]`, that are applied one after another to today
 * to find the next run.
 *
 * Each entry must be text that PHP's date parser accepts. An entry it cannot
 * read used to be stored and then fail, or be ignored, when the schedule was
 * next worked out, so the distributor never ran. The whole schedule is stored
 * as JSON in one column and has to fit it.
 */
class IsDateModifierList implements Validation
{
    use AllowsNull;

    public const MAX_ENTRIES = 12;
    public const MAX_ENTRY_LENGTH = 64;

    protected int $maxEncodedLength;
    protected string $message = '';

    /**
     * @param int $maxEncodedLength Length of the column the schedule is stored in, as JSON.
     */
    public function __construct(int $maxEncodedLength = 255)
    {
        $this->maxEncodedLength = $maxEncodedLength;
    }

    /**
     * Whether PHP's date parser accepts a modifier.
     */
    public static function isModifier(string $modifier): bool
    {
        if (trim($modifier) === '' || mb_strlen($modifier) > self::MAX_ENTRY_LENGTH) {
            return false;
        }

        // strtotime() reads the same language DateTime::modify() does, and it
        // reports a string it cannot read by returning false on every PHP
        // version, where modify() warns before 8.3 and throws from 8.3 on.
        return strtotime($modifier, 1768478400) !== false;
    }

    /** @inheritDoc */
    public function isValid(string $key, Request $request): bool
    {
        if ($this->isAllowedNull($key, $request)) {
            return true;
        }

        $value = $request->getParam($key);

        if (!is_array($value) || !ArrayShape::isList($value)) {
            $this->message = "$key must be a list of date modifiers, got " . ValueDescriber::describe($value) . '.';

            return false;
        }

        if (count($value) > self::MAX_ENTRIES) {
            $this->message = "$key must hold " . self::MAX_ENTRIES . ' entries or fewer.';

            return false;
        }

        foreach ($value as $position => $modifier) {
            if (!is_string($modifier) || !self::isModifier($modifier)) {
                $this->message = "$key.$position must be a date modifier of " . self::MAX_ENTRY_LENGTH
                    . ' characters or fewer that PHP can read, such as "first day of next month".';

                return false;
            }
        }

        if (strlen((string) json_encode($value)) > $this->maxEncodedLength) {
            $this->message = "$key is too long to store. Use fewer or shorter entries.";

            return false;
        }

        return true;
    }

    /** @inheritDoc */
    public function getErrorMessage(string $key, Request $request): string
    {
        return $this->message;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return ['maxEntries' => self::MAX_ENTRIES, 'maxEntryLength' => self::MAX_ENTRY_LENGTH];
    }

    /** @inheritDoc */
    public function getType(): string
    {
        return 'INVALID_SCHEDULE';
    }
}
