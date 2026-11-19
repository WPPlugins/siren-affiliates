<?php

namespace Siren\EmailConfirmations\Core\Models;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;

/**
 * The time an organization's founder has to confirm their email address,
 * after signing up and starting work before confirming it.
 *
 * The row exists from signup until the address is confirmed, then it goes.
 * While it exists, the organization may build but may not reach people or
 * move money. For {@see GRACE_SECONDS} after signup the founder signs in on
 * the password alone. After that, sign-in asks for the emailed code again.
 * An account still unconfirmed {@see CLOSE_AFTER_SECONDS} after signup is
 * closed: nobody can sign in and nothing runs for it, and its data is kept.
 * {@see ERASE_AFTER_SECONDS} after signup the data is erased, unless support
 * reopened the account first. The founder is warned on the days in
 * {@see WARNING_DAYS}: three times in the first three weeks, then three more
 * in the week the account closes.
 *
 * `warnedAt` is when the last warning went. Every warning due at or before
 * it counts as handled, so each goes once, and a sweep that catches up after
 * an outage sends only the latest one due, never a burst.
 */
final class ConfirmationWindow implements DataModel, HasSingleIntIdentity
{
    use WithSingleIntIdentity;

    /** Seven days to confirm before sign-in asks for the code. */
    public const GRACE_SECONDS = 7 * 86400;

    /** An account never confirmed is closed 30 days after signup. */
    public const CLOSE_AFTER_SECONDS = 30 * 86400;

    /**
     * A closed account's data is erased 60 days after signup, 30 days after
     * it closed, so a founder who writes in soon after can have it back.
     * Alex's ruling of 2026-10-31.
     */
    public const ERASE_AFTER_SECONDS = 60 * 86400;

    /**
     * The days after signup a warning goes: days 7, 14 and 21, then 6, 3 and
     * 1 days before the account closes on day 30. Alex's ruling of 2026-10-31.
     */
    public const WARNING_DAYS = [7, 14, 21, 24, 27, 29];

    private const DAY = 86400;

    protected ?string $createdLoginId = null;

    public function __construct(
        int $id,
        protected int $userId,
        protected int $orgId,
        protected int $openedAt,
        protected ?int $warnedAt,
        ?string $createdLoginId = null,
        protected bool $loginConfirmedAtErase = false
    ) {
        $this->id = $id;
        $this->createdLoginId = $createdLoginId;
    }

    /**
     * Whether the login's address was confirmed when the account was erased.
     * Only a row kept to retry the login's delete sets it. After the erase,
     * only someone using the login can confirm its address, so a login
     * confirmed later may be someone else's.
     */
    public function wasLoginConfirmedAtErase(): bool
    {
        return $this->loginConfirmedAtErase;
    }

    /**
     * The identity authority's id for the login this signup created, or null
     * when the signup did not create one, or nothing proves it did.
     *
     * The authority is shared with other Novatorius services, so a login
     * that was already there when this founder signed up may be someone's
     * way into something else. Only a login this signup created may be
     * deactivated or deleted.
     */
    public function getCreatedLoginId(): ?string
    {
        return $this->createdLoginId;
    }

    /** The founder whose address waits for confirmation. */
    public function getUserId(): int
    {
        return $this->userId;
    }

    /** The organization the founder signed up with. */
    public function getOrgId(): int
    {
        return $this->orgId;
    }

    /**
     * When the founder signed up, as a Unix timestamp. After support reopens
     * a closed account this is seven days before the reopening instead, and
     * `reopen-org` logs the original date first. See {@see reopenedClock()}.
     */
    public function getOpenedAt(): int
    {
        return $this->openedAt;
    }

    /** When the erase warning was sent, as a Unix timestamp. Null until then. */
    public function getWarnedAt(): ?int
    {
        return $this->warnedAt;
    }

    /** The last moment sign-in works without the code, as a Unix timestamp. */
    public function getDeadline(): int
    {
        return $this->openedAt + self::GRACE_SECONDS;
    }

    /** When the account is closed if it is still unconfirmed, as a Unix timestamp. */
    public function getClosesAt(): int
    {
        return $this->openedAt + self::CLOSE_AFTER_SECONDS;
    }

    /** When a closed account's data is erased, as a Unix timestamp. */
    public function getErasesAt(): int
    {
        return $this->openedAt + self::ERASE_AFTER_SECONDS;
    }

    /**
     * The warning due at this moment, as its day after signup, or null when
     * none is due. Only the latest warning due since the last one sent
     * counts, so a late sweep never sends several at once. No warning is
     * due once the account closes.
     */
    public function dueWarning(int $now): ?int
    {
        if ($now >= $this->getClosesAt()) {
            return null;
        }

        $due = null;

        foreach (self::WARNING_DAYS as $day) {
            $at = $this->openedAt + $day * self::DAY;

            if ($at <= $now && ($this->warnedAt === null || $at > $this->warnedAt)) {
                $due = $day;
            }
        }

        return $due;
    }

    /** The day after signup the final week of warnings starts. */
    public const FINAL_WEEK_DAY = 24;

    /**
     * Whether the account closes in less than a week: from the warning six
     * days before, on day 24 after signup.
     */
    public function isInFinalWeek(int $now): bool
    {
        return $now >= $this->openedAt + self::FINAL_WEEK_DAY * self::DAY;
    }

    /** Whole days left before the account closes, never below one while it is ahead. */
    public function daysUntilClosed(int $now): int
    {
        return max(1, (int) ceil(($this->getClosesAt() - $now) / self::DAY));
    }

    /** Whether the account is due to close, or is closed, at this moment. */
    public function isPastClosing(int $now): bool
    {
        return $now >= $this->getClosesAt();
    }

    /** Whether a closed account's data is due to go at this moment. */
    public function isPastErasing(int $now): bool
    {
        return $now >= $this->getErasesAt();
    }

    /**
     * Where the row's clock goes when support reopens a closed account.
     * `openedAt` moves to seven days ago, so the seven days of signing in on
     * the password stay used up and sign-in asks for the code, and the
     * account closes again 23 days from now if it is still unconfirmed.
     * `warnedAt` moves to now, so the warning due at that moment counts as
     * handled, since support has just spoken to the founder. The next
     * warning is the day 14 one, seven days from now.
     *
     * @return array{openedAt: int, warnedAt: int}
     */
    public static function reopenedClock(int $now): array
    {
        return ['openedAt' => $now - self::GRACE_SECONDS, 'warnedAt' => $now];
    }

    /** Whether sign-in still works without the code at this moment. */
    public function allowsSignInAt(int $now): bool
    {
        return $now < $this->getDeadline();
    }
}
