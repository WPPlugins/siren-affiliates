<?php

namespace Siren\Recipes\Core\Models;

use Siren\Collaborators\Core\Models\Collaborator;

/**
 * One entry of a recipe's `collaborators` stanza, read once into the fields
 * the importer acts on, with the rules for each.
 *
 * - `email` is trimmed. It is the entry's natural key.
 * - `fullName`, `nickname` and `referralCode` are trimmed, and null when
 *   blank, so a blank cell never clears what someone already has.
 * - `onExisting` says what happens to someone who already exists:
 *   {@see MERGE}, {@see UPDATE} or {@see SKIP}.
 * - `invitation` asks for an email with a link to set up their account.
 * - `meta` holds custom fields, by name, as text.
 */
final class RecipeCollaboratorEntry
{
    public const MERGE = 'merge';
    public const UPDATE = 'update';
    public const SKIP = 'skip';

    /** The statuses an update may set. Invited comes only from an invitation. */
    public const UPDATE_STATUSES = ['active', 'pending', 'inactive'];

    /**
     * @param array<string, string> $meta
     */
    public function __construct(
        public readonly string $email,
        public readonly ?string $fullName,
        public readonly ?string $nickname,
        public readonly ?string $status,
        public readonly ?string $referralCode,
        public readonly string $onExisting,
        public readonly bool $invite,
        public readonly ?string $message,
        public readonly string $statusOnAccept,
        public readonly array $meta
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $invitation = $data['invitation'] ?? null;
        $onExisting = $data['onExisting'] ?? null;
        $statusOnAccept = is_array($invitation) ? ($invitation['statusOnAccept'] ?? null) : null;
        $meta = [];

        foreach (is_array($data['meta'] ?? null) ? $data['meta'] : [] as $name => $value) {
            if (is_scalar($value)) {
                $meta[(string) $name] = trim((string) $value);
            }
        }

        return new self(
            is_string($data['email'] ?? null) ? trim($data['email']) : '',
            self::text($data['fullName'] ?? null),
            self::text($data['nickname'] ?? null),
            self::text($data['status'] ?? null),
            self::text($data['referralCode'] ?? null),
            in_array($onExisting, [self::MERGE, self::UPDATE, self::SKIP], true) ? $onExisting : self::MERGE,
            is_array($invitation),
            is_array($invitation) && is_string($invitation['message'] ?? null) ? $invitation['message'] : null,
            in_array($statusOnAccept, ['active', 'pending'], true) ? $statusOnAccept : 'active',
            $meta
        );
    }

    /**
     * The status a new collaborator gets. Only an invitation makes someone
     * invited, so an entry that names it without one makes them pending.
     */
    public function statusForNew(): string
    {
        $status = $this->status ?? 'active';

        if ($status === Collaborator::INVITED) {
            return $this->invite ? Collaborator::INVITED : 'pending';
        }

        return $status;
    }

    /**
     * The status an update sets, or null when the entry sets none it may.
     */
    public function statusForUpdate(): ?string
    {
        return in_array($this->status, self::UPDATE_STATUSES, true) ? $this->status : null;
    }

    /**
     * Why a referral code can't be used, in words a merchant reads, or null
     * when it can. A code travels in a link, so it holds letters, numbers,
     * dashes, underscores, dots and tildes, the characters a link carries
     * as they are, and nothing is changed to make it fit.
     */
    public static function referralCodeProblem(string $code): ?string
    {
        if (mb_strlen($code) > 255) {
            return 'The referral code ' . mb_substr($code, 0, 40) . '… is longer than 255 characters.';
        }

        if (preg_match('/^[\p{L}\p{N}._~-]+$/u', $code) !== 1) {
            return 'The referral code ' . $code . ' can only use letters, numbers, dashes, underscores, dots and tildes, so it would not work in a link.';
        }

        return null;
    }

    protected static function text(mixed $value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
