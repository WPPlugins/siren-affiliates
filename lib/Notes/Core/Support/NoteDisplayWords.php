<?php

namespace Siren\Notes\Core\Support;

/**
 * The words a note shows for a person it names, chosen when the note is shown.
 *
 * A note stores no personal data. It links a person's record, and the name or
 * address comes from that record each time the note is read. When the record
 * is gone, because the person was removed or erased, the note reads a neutral
 * phrase and nothing of the person is left in it.
 *
 * An older note may still carry a stored address in its `memberEmail` detail.
 * The linked record wins when it can be read. A note that links a member whose
 * record cannot be read reads "a member", and the stored address is not shown.
 * The stored address shows only for a note that links no member at all, since
 * nothing else says who acted.
 */
final class NoteDisplayWords
{
    /** What `{memberEmail}` reads when no member can be found. */
    public const A_MEMBER = 'a member';

    /** What `{memberEmail}` reads when no member acted, so Siren did it on its own. */
    public const THE_SYSTEM = 'the system';

    /** What a name placeholder reads when its record cannot be found. */
    private const FALLBACKS = [
        'memberEmail' => self::A_MEMBER,
        'affectedMemberEmail' => self::A_MEMBER,
        'collaboratorName' => 'a collaborator',
        'collaboratorEmail' => 'a collaborator',
        'customerLabel' => 'a customer',
    ];

    /**
     * The name placeholders of records, each with the id placeholder and the
     * noun a note falls back on when the record's name cannot be read.
     */
    private const RECORD_NAMES = [
        'conversionName' => ['conversionId', 'conversion'],
        'transactionName' => ['transactionId', 'transaction'],
    ];

    /**
     * The words for `{memberEmail}`, or null when the note names no one.
     *
     * @param string|null $stored The `memberEmail` detail stored with the note, if any.
     * @param bool $linked Whether the note links a member's record.
     * @param string|null $live The address read from that record, or null when it cannot be read.
     */
    public static function memberWords(?string $stored, bool $linked, ?string $live): ?string
    {
        $stored = trim((string) $stored);

        // The system acted. No member is behind the note, whoever it links.
        if (strcasecmp($stored, self::THE_SYSTEM) === 0) {
            return $stored;
        }

        if ($linked) {
            return $live !== null && trim($live) !== '' ? trim($live) : self::A_MEMBER;
        }

        return $stored === '' ? null : $stored;
    }

    /**
     * The data with a neutral phrase for each person placeholder the template
     * uses and the data leaves empty, and with a phrase that begins a sentence
     * capitalized.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function withFallbacks(array $data, string $template): array
    {
        foreach (self::FALLBACKS as $name => $words) {
            $at = strpos($template, '{' . $name . '}');

            if ($at === false) {
                continue;
            }

            $value = isset($data[$name]) && is_scalar($data[$name]) ? trim((string) $data[$name]) : '';
            $value = $value === '' ? $words : $value;

            if (in_array(strtolower($value), [self::A_MEMBER, self::THE_SYSTEM, 'someone', 'a collaborator', 'a customer'], true)) {
                $value = self::beginsSentence($template, $at) ? ucfirst(strtolower($value)) : strtolower($value);
            }

            $data[$name] = $value;
        }

        // A record's name starts in lower case, such as "order #1043", and is
        // capitalized when it begins a sentence. One that cannot be read
        // reads by its number, or "a conversion" when even that is unknown.
        foreach (self::RECORD_NAMES as $name => [$idName, $noun]) {
            $at = strpos($template, '{' . $name . '}');

            if ($at === false) {
                continue;
            }

            $value = isset($data[$name]) && is_scalar($data[$name]) ? trim((string) $data[$name]) : '';

            if ($value === '') {
                $id = isset($data[$idName]) && is_scalar($data[$idName]) ? trim((string) $data[$idName]) : '';
                $value = $id !== '' ? $noun . ' #' . $id : 'a ' . $noun;
            }

            $data[$name] = self::beginsSentence($template, $at) ? ucfirst($value) : $value;
        }

        return $data;
    }

    private static function beginsSentence(string $template, int $at): bool
    {
        return $at === 0 || preg_match('/[.!?]\s$/', substr($template, max(0, $at - 2), 2)) === 1;
    }
}
