<?php

namespace Siren\Notes\Core\Support;

/**
 * Carries a few words of detail with a note's blueprint key.
 *
 * A note stores only its blueprint key, and its text is filled in from the
 * records it links to. Some details belong to no record with a numeric id:
 * the integration a Property connected, a coupon code, a currency's name, or
 * the name of a Property that was deleted. Those ride in the stored content
 * after the key, as a query string:
 *
 *     program_added_to_property
 *     property_integration_connected?integration=Stripe
 *
 * {@see keyOf()} gives back the blueprint key and {@see detailsOf()} the
 * details, so a note with no details reads exactly as before. A detail never
 * replaces a value read from a linked record. It only fills a placeholder no
 * record filled.
 *
 * Details are shown to anyone who can read the note. Never put a secret,
 * token or key in one. Never put personal data in one either: no email
 * address, name, phone number or IP address of a member, collaborator or
 * customer. Link the person's record as a note source instead, and the note
 * reads the name or address from it when it is shown
 * ({@see NoteDisplayWords}). A detail may carry a marker that holds no
 * personal data, such as "the system" for a note no member acted on.
 */
final class NoteDetails
{
    /** The width of the notes table's content column. */
    public const MAX_CONTENT_LENGTH = 255;

    /** The longest a single detail may be before it is cut short. */
    public const MAX_VALUE_LENGTH = 80;

    private const SEPARATOR = '?';

    /** The detail that names the member who acted, which never holds an address. */
    private const MEMBER_DETAIL = 'memberEmail';

    /** What the member detail reads when it was handed an address, which a note never stores. */
    private const MEMBER_FALLBACK = 'a member';

    /**
     * The content to store for a blueprint key and its details.
     *
     * Values are cut to {@see MAX_VALUE_LENGTH} characters. When the whole
     * still does not fit the content column, the longest detail is cut
     * shorter until it does, and a detail cut to nothing is dropped. The key
     * itself is always kept whole.
     *
     * A note stores no personal data, so the member detail never holds an
     * address. A writer links the member's record, and the address is read
     * from it when the note is shown. A member detail that is handed an
     * address anyway is stored as "a member".
     *
     * @param array<string, scalar|null> $details
     */
    public static function compose(string $key, array $details = []): string
    {
        $clean = [];

        foreach ($details as $name => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $value = (string) $value;

            if ((string) $name === self::MEMBER_DETAIL && str_contains($value, '@')) {
                $value = self::MEMBER_FALLBACK;
            }

            $clean[(string) $name] = mb_substr($value, 0, self::MAX_VALUE_LENGTH);
        }

        while ($clean !== []) {
            $content = $key . self::SEPARATOR . http_build_query($clean, '', '&', PHP_QUERY_RFC3986);

            if (strlen($content) <= self::MAX_CONTENT_LENGTH) {
                return $content;
            }

            $longest = self::longest($clean);
            $length = mb_strlen($clean[$longest]);

            if ($length <= 1) {
                unset($clean[$longest]);
                continue;
            }

            $clean[$longest] = mb_substr($clean[$longest], 0, intdiv($length * 3, 4));
        }

        return $key;
    }

    /**
     * The name of the detail that takes the most room once encoded.
     *
     * @param non-empty-array<string, string> $details
     */
    private static function longest(array $details): string
    {
        $longest = (string) array_key_first($details);

        foreach ($details as $name => $value) {
            if (strlen(rawurlencode($value)) > strlen(rawurlencode($details[$longest]))) {
                $longest = (string) $name;
            }
        }

        return $longest;
    }

    /**
     * The blueprint key of stored content.
     */
    public static function keyOf(string $content): string
    {
        $at = strpos($content, self::SEPARATOR);

        return $at === false ? $content : substr($content, 0, $at);
    }

    /**
     * The details stored with a note, or an empty list for a note with none.
     *
     * @return array<string, string>
     */
    public static function detailsOf(string $content): array
    {
        $at = strpos($content, self::SEPARATOR);

        if ($at === false) {
            return [];
        }

        parse_str(substr($content, $at + 1), $parsed);

        $details = [];

        foreach ($parsed as $name => $value) {
            if (is_string($value)) {
                $details[(string) $name] = $value;
            }
        }

        return $details;
    }
}
