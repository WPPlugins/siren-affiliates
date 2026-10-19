<?php

namespace Siren\Users\Core\Services;

/**
 * The one place that decides whether a new password is good enough.
 *
 * Every endpoint that sets a password asks here: signup, invite acceptance,
 * collaborator registration and password reset. The rules follow current
 * guidance (NIST SP 800-63B): favor length, refuse passwords an attacker
 * tries first, and do not demand symbols or mixed case.
 *
 *  - At least {@see MIN_LENGTH} characters.
 *  - No more than {@see MAX_BYTES} bytes, because the hash ignores anything
 *    past that point and a password must not be silently cut short.
 *  - Not the account's email address or organization name, on its own or
 *    with digits and symbols tacked on.
 *  - Not built from a common password, a keyboard run, or one short pattern
 *    repeated.
 *
 * When an external identity authority (Zitadel) owns passwords, its own
 * complexity policy runs after this one. A password has to pass both, and a
 * refusal from the authority reaches the person as
 * {@see \Siren\Users\Service\Exceptions\PasswordRejectedException}.
 *
 * The frontend mirrors the length and hint text in
 * frontend/src/platform/saas/passwordPolicy.ts. This class is the authority.
 */
class PasswordPolicy
{
    public const MIN_LENGTH = 12;
    public const MAX_BYTES = 72;

    public const HINT = 'Use at least 12 characters. Avoid common passwords, your email address and your organization name.';

    private const TOO_SHORT = 'Password must be at least 12 characters.';
    private const TOO_LONG = 'Password must be 72 characters or fewer.';
    private const TOO_COMMON = 'That password is too common. Choose one that is harder to guess.';
    private const TOO_PERSONAL = 'Password must not be your email address or organization name.';

    private const KEYBOARD_RUNS = [
        '1234567890',
        'abcdefghijklmnopqrstuvwxyz',
        'qwertyuiop',
        'asdfghjkl',
        'zxcvbnm',
        'qwertyuiopasdfghjklzxcvbnm',
    ];

    /** @var array<string, true>|null */
    private ?array $common = null;

    /**
     * @param string $password The password as typed.
     * @param array<int, string|null> $personal Things the password must not
     *        be: the account's email address, the organization's name.
     * @return string|null Null when the password is acceptable, otherwise a
     *         sentence the person can act on.
     */
    public function check(string $password, array $personal = []): ?string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            return self::TOO_SHORT;
        }

        if (strlen($password) > self::MAX_BYTES) {
            return self::TOO_LONG;
        }

        $lower = mb_strtolower($password);

        if ($this->isPersonal($lower, $personal)) {
            return self::TOO_PERSONAL;
        }

        if ($this->isCommon($lower)) {
            return self::TOO_COMMON;
        }

        return null;
    }

    /**
     * @param array<int, string|null> $personal
     */
    private function isPersonal(string $lower, array $personal): bool
    {
        $whole = $this->lettersAndDigits($lower);
        $core = $this->core($lower);

        foreach ($personal as $value) {
            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $value = mb_strtolower(trim($value));
            $candidates = [$value];

            // For an email, the part before the @ is refused as well.
            $at = strpos($value, '@');
            if ($at !== false && $at > 0) {
                $candidates[] = substr($value, 0, $at);
            }

            foreach ($candidates as $candidate) {
                $plain = $this->lettersAndDigits($candidate);

                // Very short names would match by accident.
                if (strlen($plain) < 3) {
                    continue;
                }

                if ($whole === $plain || $core === $plain || $core === $this->core($candidate)) {
                    return true;
                }

                // The name repeated to reach the length, such as "acmeacmeacme".
                if ($this->isRepetitionOf($whole, $plain)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isCommon(string $lower): bool
    {
        $whole = $this->lettersAndDigits($lower);

        // "aaaaaaaaaaaa", "121212121212": too few different characters to matter.
        if (count(array_unique(mb_str_split($lower))) < 4) {
            return true;
        }

        if ($this->isKeyboardRun($whole)) {
            return true;
        }

        if ($this->isShortPatternRepeated($whole)) {
            return true;
        }

        $list = $this->commonList();

        foreach ([$whole, $this->core($lower), $this->lettersAndDigits($this->undoSwaps($this->trimEnds($lower)))] as $candidate) {
            if ($candidate === '') {
                // Nothing but digits and symbols once trimmed, such as a
                // date or a phone number padded with punctuation.
                return ctype_digit($whole) || $whole === '';
            }

            if (isset($list[$candidate])) {
                return true;
            }

            foreach (array_keys($list) as $word) {
                if (strlen($word) >= 4 && $this->isRepetitionOf($candidate, $word)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** True for a slice of a keyboard row or of the alphabet, either direction. */
    private function isKeyboardRun(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        foreach (self::KEYBOARD_RUNS as $run) {
            $long = str_repeat($run, (int) ceil(self::MAX_BYTES / strlen($run)) + 1);

            if (str_contains($long, $value) || str_contains(strrev($long), $value)) {
                return true;
            }
        }

        return false;
    }

    /** True for one unit of up to four characters repeated, such as "abcabcabcabc". */
    private function isShortPatternRepeated(string $value): bool
    {
        for ($size = 1; $size <= 4; $size++) {
            if ($this->isRepetitionOf($value, substr($value, 0, $size))) {
                return true;
            }
        }

        return false;
    }

    private function isRepetitionOf(string $value, string $unit): bool
    {
        $unitLength = strlen($unit);
        $length = strlen($value);

        if ($unitLength === 0 || $length <= $unitLength || $length % $unitLength !== 0) {
            return false;
        }

        return str_repeat($unit, intdiv($length, $unitLength)) === $value;
    }

    /** The password with digits and symbols trimmed from both ends. */
    private function core(string $lower): string
    {
        return $this->lettersAndDigits($this->trimEnds($lower));
    }

    private function trimEnds(string $lower): string
    {
        return preg_replace('/^[^\p{L}]+|[^\p{L}]+$/u', '', $lower) ?? '';
    }

    private function lettersAndDigits(string $value): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? '';
    }

    /** Undoes the letter swaps people use to dress up a common word. */
    private function undoSwaps(string $lower): string
    {
        return strtr($lower, ['@' => 'a', '4' => 'a', '0' => 'o', '1' => 'i', '!' => 'i', '3' => 'e', '$' => 's', '5' => 's', '7' => 't']);
    }

    /**
     * @return array<string, true>
     */
    private function commonList(): array
    {
        if ($this->common === null) {
            /** @var string[] $words */
            $words = require dirname(__DIR__) . '/Data/common-passwords.php';
            $this->common = array_fill_keys($words, true);
        }

        return $this->common;
    }
}
