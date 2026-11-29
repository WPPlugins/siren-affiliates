<?php

namespace Siren\Notes\Core\Support;

use Siren\Notes\Core\Models\Note;

/**
 * What makes a note handwritten, and how the records it names are written in
 * its body.
 *
 * A handwritten note is a note whose `content` is the {@see self::KEY}
 * blueprint and whose `body` holds what a member wrote. The author is linked
 * as a `user` source, never copied, like the member in any other note.
 *
 * A body names another record as `{type:id}`, such as `{program:42}`. The body
 * holds the record's id and never its name, so a rename shows everywhere and
 * the note keeps nothing that can go stale. Braces that do not form a
 * token are ordinary text.
 */
final class HandwrittenNote
{
    /** The blueprint key of a handwritten note. */
    public const KEY = 'handwritten_note';

    /** The blueprint key of the note that records a handwritten note was deleted. */
    public const DELETED_KEY = 'handwritten_note_deleted';

    /** The blueprint key of the note that records a rejection reason was deleted. */
    public const DELETED_REASON_KEY = 'handwritten_reason_deleted';

    /** The most characters a body holds. */
    public const MAX_BODY_LENGTH = 2000;

    /**
     * The most characters the reason a member gives for rejecting a
     * conversion holds, counted in code points, as the screen counts them.
     */
    public const MAX_REASON_LENGTH = 280;

    /**
     * The source type that ties a rejection reason to the note recording the
     * rejection. The source id is that note's id, so the screen shows the two
     * together and a note written later on the same conversion stays apart.
     */
    public const REASON_FOR_SOURCE_TYPE = 'note';

    /** The most records one body can name. */
    public const MAX_LINKS = 20;

    private const TOKEN = '/\{([a-z_]+):([1-9][0-9]{0,17})\}/';

    public static function is(Note $note): bool
    {
        return $note->getContent() === self::KEY;
    }

    /**
     * Whether a note is the line a deleted handwritten note left, which holds
     * the deleted text for the members who may read it.
     */
    public static function isDeletionLine(Note $note): bool
    {
        return in_array(NoteDetails::keyOf($note->getContent()), [self::DELETED_KEY, self::DELETED_REASON_KEY], true);
    }

    /**
     * Names one text a note said: its words and when they were written. Two
     * edits that start from the same text name the same one.
     */
    public static function textKey(Note $note): string
    {
        $date = $note->getEditedDate() ?? $note->getCreatedDate();

        return sha1($date->format('Y-m-d H:i:s') . "\n" . (string) $note->getBody());
    }

    public static function token(string $type, int $id): string
    {
        return '{' . $type . ':' . $id . '}';
    }

    /**
     * The records a body names, once each, in the order they first appear.
     *
     * @param list<string>|null $types Only tokens of these types count. A token of any other
     *                                 type is ordinary text. Null counts every type.
     * @return list<array{sourceType: string, sourceId: int}>
     */
    public static function tokensIn(string $body, ?array $types = null): array
    {
        preg_match_all(self::TOKEN, $body, $matches, PREG_SET_ORDER);

        $found = [];

        foreach ($matches as $match) {
            if ($types !== null && !in_array($match[1], $types, true)) {
                continue;
            }

            $found[$match[1] . ':' . $match[2]] = ['sourceType' => $match[1], 'sourceId' => (int) $match[2]];
        }

        return array_values($found);
    }

    /**
     * The body as plain text, each token replaced by the label given for it.
     * A token with no label is not a link of this note, so it stays as typed.
     *
     * @param array<string, string> $labels Label of each record, keyed `type:id`.
     */
    public static function plain(string $body, array $labels): string
    {
        return (string) preg_replace_callback(
            self::TOKEN,
            static fn(array $match): string => $labels[$match[1] . ':' . $match[2]] ?? $match[0],
            $body
        );
    }

    /**
     * The body with each token replaced, in one pass, by what $replace
     * answers for it: an id, which the token then names, or words, which
     * never read as a token.
     *
     * The format has no way to write a token as plain text, since braces
     * around a type and an id always name a record. So a brace in the words
     * reads as a parenthesis, and so does a brace of the body that would
     * close a token around them, such as the braces of `{{collaborator:3}}`
     * around a name that reads "program:5". The result names no record but
     * the ones $replace answered with an id.
     *
     * @param callable(string, int): (int|string) $replace Given a token's type and id, the id the token names now, or the words that take its place.
     */
    public static function mapTokens(string $body, callable $replace): string
    {
        preg_match_all(self::TOKEN, $body, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $mapped = '';
        $answeredTokens = [];
        $from = 0;

        foreach ($matches as $match) {
            [$whole, $at] = $match[0];
            $mapped .= substr($body, $from, $at - $from);
            $answer = $replace($match[1][0], (int) $match[2][0]);

            if (is_int($answer)) {
                $answeredTokens[strlen($mapped)] = true;
                $mapped .= self::token($match[1][0], $answer);
            } else {
                $mapped .= strtr($answer, '{}', '()');
            }

            $from = $at + strlen($whole);
        }

        $mapped .= substr($body, $from);

        // A token found anywhere else was closed around words by the body's
        // own braces. Its braces read as parentheses. A brace changed to a
        // parenthesis is the same length, so each answered token stays put.
        preg_match_all(self::TOKEN, $mapped, $found, PREG_OFFSET_CAPTURE);

        foreach ($found[0] as [$token, $at]) {
            if (!isset($answeredTokens[$at])) {
                $mapped[$at] = '(';
                $mapped[$at + strlen($token) - 1] = ')';
            }
        }

        return $mapped;
    }

    /**
     * How to name a record that has no name, such as "Conversion #42".
     */
    public static function fallbackLabel(string $type, int $id): string
    {
        return ucfirst(str_replace('_', ' ', $type)) . ' #' . $id;
    }

    /**
     * How to name a linked record, from the data its type resolves.
     *
     * @param array<string, mixed> $data
     */
    public static function labelFor(string $type, int $id, array $data): string
    {
        $key = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $type)))) . 'Name';
        $name = $data[$key] ?? null;

        return is_string($name) && trim($name) !== '' ? $name : self::fallbackLabel($type, $id);
    }
}
