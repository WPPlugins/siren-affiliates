<?php

namespace Siren\Notes\Core\Support;

/**
 * Works out what a save changed, in words a merchant reads in an activity feed.
 *
 * A record's settings are described as a list of readable values keyed by a
 * plain-words label, such as `commission rate => 15%`. {@see changes()} sets
 * the list from before a save beside the list from after it and names each
 * setting that differs. Neither list is ever compared by type, so a stored
 * `10` and a stored `"10"` are the same value.
 *
 * A note keeps its values in {@see NoteDetails}, which cuts a value that is too
 * long and cuts the longest value again when the whole is too long for the
 * content column. A value cut in the middle misleads, so {@see readable()}
 * says whether the values of a change can be shown whole, and a change that
 * cannot is noted by its setting name alone.
 *
 * A name that has to be kept with a note, such as the name of a record that was
 * deleted, is shortened by {@see fitName()} to whole characters and an ellipsis,
 * and never cut inside a character.
 */
final class SettingEdits
{
    /**
     * The settings whose value is text a member typed freely. Such a value can
     * hold a name, an address or a phone number, so a note never stores it. A
     * change to one is noted by its label alone.
     */
    public const FREE_TEXT_LABELS = ['description'];

    /** The value of a setting that is not set. */
    public const NONE = '';

    /**
     * The settings that differ between two lists, in the order they appear.
     *
     * @param array<string, string> $before
     * @param array<string, string> $after
     * @return list<array{label: string, old: string, new: string}>
     */
    public static function changes(array $before, array $after): array
    {
        $changes = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $label) {
            $old = (string) ($before[$label] ?? self::NONE);
            $new = (string) ($after[$label] ?? self::NONE);

            if ($old !== $new) {
                $changes[] = ['label' => (string) $label, 'old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    /**
     * Whether a setting's value is free text, which a note never stores.
     */
    public static function isFreeText(string $label): bool
    {
        return in_array(strtolower(trim($label)), self::FREE_TEXT_LABELS, true);
    }

    /**
     * Whether a value reads as words. A stored list or object does not.
     */
    public static function isWords(string $value): bool
    {
        $value = trim($value);

        return $value === '' || !in_array($value[0], ['{', '['], true);
    }

    /**
     * Whether every given detail would be stored whole under a blueprint key.
     *
     * @param array<string, scalar|null> $details
     */
    public static function readable(string $key, array $details): bool
    {
        $stored = NoteDetails::detailsOf(NoteDetails::compose($key, $details));

        foreach ($details as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            if (($stored[$name] ?? null) !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    /**
     * A stored name for an id or a code, in lower-case words: `oldestBindingWins`
     * reads `oldest binding wins`.
     */
    public static function words(string $code): string
    {
        $spaced = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', str_replace(['_', '-', '.'], ' ', $code));

        return strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $spaced)));
    }

    /**
     * A percent in the plain form the dashboard shows: `15%`, `12.5%`.
     *
     * @param mixed $rate
     */
    public static function percent($rate): string
    {
        $number = is_numeric($rate) ? (float) $rate : 0.0;

        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.') . '%';
    }

    /** What ends a name that was shortened. */
    public const ELLIPSIS = '…';

    /**
     * A name shortened so that the note holding it stays whole.
     *
     * The name is kept as it is when it fits the content column beside the
     * other details and under the longest a single detail may be. Otherwise
     * it is cut at a whole character and ends with an ellipsis. Characters are
     * counted as characters, so a name in Chinese or Japanese is never cut
     * inside a character, and each one is paid for at its encoded size.
     *
     * @param array<string, scalar|null> $others The other details the note holds.
     */
    public static function fitName(string $key, array $others, string $detail, string $name): string
    {
        $name = trim($name);

        $fits = static function (string $candidate) use ($key, $others, $detail): bool {
            if (mb_strlen($candidate) > NoteDetails::MAX_VALUE_LENGTH) {
                return false;
            }

            $content = $key . '?' . http_build_query($others + [$detail => $candidate], '', '&', PHP_QUERY_RFC3986);

            return strlen($content) <= NoteDetails::MAX_CONTENT_LENGTH;
        };

        if ($fits($name)) {
            return $name;
        }

        $kept = mb_strlen($name);

        while ($kept > 0) {
            $kept--;
            $candidate = rtrim(mb_substr($name, 0, $kept)) . self::ELLIPSIS;

            if ($fits($candidate)) {
                return $candidate;
            }
        }

        return self::ELLIPSIS;
    }
}
