<?php

namespace Siren\Notes\Core\Support;

/**
 * The member address an older note still stores in its content.
 *
 * Until 2026-11-05 a note about something a member did stored that member's
 * address as its `memberEmail` detail, after the blueprint key:
 *
 *     program_status_changed?previousStatus=active&newStatus=inactive&memberEmail=alex%40example.com
 *
 * A note now stores a marker that holds no personal data, "a member", "the
 * system" or "Someone", and links the member's record, so the address is read
 * from the member when the note is shown ({@see NoteDisplayWords}). This reads
 * what the older writer stored and gives the content the current writer would
 * have stored. Only the address changes. Every other detail keeps its place
 * and its spelling.
 *
 * The older writer cut an address that did not fit the content column, so a
 * value that is not one of the markers counts as an address even when it has
 * no "@" left in it.
 */
final class StoredMemberAddress
{
    /** The detail that held the address. */
    private const DETAIL = 'memberEmail';

    /** What the detail holds when no address is stored, in lower case. */
    private const MARKERS = ['a member', 'the system', 'someone'];

    /** What the current writer stores when a member acted. */
    private const MEMBER = 'a member';

    private const SEPARATOR = '?';

    /**
     * The address stored in the content's `memberEmail` detail, or null when
     * it holds none.
     */
    public static function in(string $content): ?string
    {
        $at = strpos($content, self::SEPARATOR);

        if ($at === false) {
            return null;
        }

        foreach (explode('&', substr($content, $at + 1)) as $pair) {
            $value = self::addressOfPair($pair);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    /**
     * The content with the address replaced by "a member", the way the current
     * writer stores it, or the content as it is when it holds no address.
     */
    public static function without(string $content): string
    {
        $at = strpos($content, self::SEPARATOR);

        if ($at === false || self::in($content) === null) {
            return $content;
        }

        $pairs = explode('&', substr($content, $at + 1));

        foreach ($pairs as $index => $pair) {
            if (self::addressOfPair($pair) !== null) {
                $pairs[$index] = self::DETAIL . '=' . rawurlencode(self::MEMBER);
            }
        }

        return substr($content, 0, $at + 1) . implode('&', $pairs);
    }

    /**
     * The address in one `name=value` pair of the stored details, or null when
     * the pair is another detail or holds a marker.
     */
    private static function addressOfPair(string $pair): ?string
    {
        $equals = strpos($pair, '=');

        if ($equals === false || urldecode(substr($pair, 0, $equals)) !== self::DETAIL) {
            return null;
        }

        $value = trim(urldecode(substr($pair, $equals + 1)));

        return $value === '' || in_array(strtolower($value), self::MARKERS, true) ? null : $value;
    }
}
