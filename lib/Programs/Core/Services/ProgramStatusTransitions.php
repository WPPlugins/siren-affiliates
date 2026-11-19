<?php

namespace Siren\Programs\Core\Services;

/**
 * Which status a program may move to from the one it has, and which saves
 * need the program to be ready to run. Pure: it reads only its arguments.
 *
 * A program has gone live once it has been `active` or `inactive`. A program
 * created before drafts existed has always been live. A draft has not, and
 * keeps that while it sits in the trash, through the `notYetLive` mark that
 * ProgramGoLiveRecord keeps. `everLive()` turns the stored status and that
 * mark into the one fact the rules below read.
 *
 * - A new program may be created as `active`, `inactive` or `draft`.
 * - A draft may become `active` or `inactive` once it is ready, stay a draft,
 *   or be trashed (`deleted`).
 * - A program that has gone live never becomes a draft again, directly or by
 *   way of the trash. Engine code treats a draft as a program that still
 *   exists, so the engagements a live program made would go on converting
 *   while its edits were no longer checked.
 * - A trashed program comes back as `inactive` when it has gone live, and as
 *   `draft` when it has not.
 *
 * ProgramStatusGuard applies these rules for every writer of a program's
 * status: the create and update routes, the bulk actions and the recipe import.
 */
final class ProgramStatusTransitions
{
    public const ACTIVE = 'active';
    public const INACTIVE = 'inactive';
    public const DRAFT = 'draft';
    public const DELETED = 'deleted';

    /**
     * Whether the program has gone live. `$storedStatus` is null for a program
     * not yet created.
     *
     * - null or `draft`: false.
     * - `active` or `inactive`: true.
     * - `deleted`: true unless it holds the `notYetLive` mark.
     * - any other status: true, the safe answer for a status these rules do not know.
     */
    public function everLive(?string $storedStatus, bool $holdsNotYetLiveMark): bool
    {
        if ($storedStatus === null || $storedStatus === self::DRAFT) {
            return false;
        }

        if ($storedStatus === self::DELETED) {
            return !$holdsNotYetLiveMark;
        }

        return true;
    }

    /**
     * The statuses a program may be given. `$from` is null for a new program.
     *
     * - null: active, inactive, draft.
     * - draft: draft, active, inactive, deleted.
     * - active or inactive: active, inactive, deleted.
     * - deleted: deleted, active, inactive, and draft only when it never went live.
     * - any other stored status: none.
     *
     * @return string[]
     */
    public function allowedTargets(?string $from, bool $everLive): array
    {
        switch ($from) {
            case null:
                return [self::ACTIVE, self::INACTIVE, self::DRAFT];
            case self::DRAFT:
                return [self::DRAFT, self::ACTIVE, self::INACTIVE, self::DELETED];
            case self::ACTIVE:
            case self::INACTIVE:
                return [self::ACTIVE, self::INACTIVE, self::DELETED];
            case self::DELETED:
                $targets = [self::DELETED, self::ACTIVE, self::INACTIVE];
                if (!$everLive) {
                    $targets[] = self::DRAFT;
                }

                return $targets;
            default:
                return [];
        }
    }

    /**
     * Whether this save needs the program to pass the readiness check first.
     * `$changesSettings` is true when the save sends any field besides `id`,
     * `status` and `setupProgress`, the same test ProgramStatusGuard applies.
     *
     * - A save that makes the program `active` from another status: always,
     *   so a program whose currency is gone can't be turned back on by a save
     *   that sends only the status.
     * - A program that went live and a save that changes a setting: always,
     *   whatever status the save leaves, so a live program can't be edited
     *   into a state that pays nothing, such as a cascade with no group, and
     *   then restored from the trash without a check.
     * - Otherwise, a save that leaves the program `draft` or `deleted`: never.
     *   A draft, or a draft in the trash, may be edited freely.
     * - Otherwise, a save that leaves it `active` or `inactive`:
     *   - from nothing or from `draft`: always.
     *   - from `deleted` when it never went live: always.
     *   - a save that changes a setting: always.
     *   - a save that only moves a program that went live to `inactive` or
     *     back from the trash to `inactive`: never, so any live program can
     *     always be paused or restored.
     */
    public function needsReadiness(?string $from, string $to, bool $everLive, bool $changesSettings): bool
    {
        if ($everLive && $changesSettings) {
            return true;
        }

        if ($to === self::ACTIVE && $from !== self::ACTIVE) {
            return true;
        }

        if ($to !== self::ACTIVE && $to !== self::INACTIVE) {
            return false;
        }

        if ($from === null || $from === self::DRAFT) {
            return true;
        }

        if ($from === self::DELETED && !$everLive) {
            return true;
        }

        return $changesSettings;
    }

    /** The status a restore from the trash gives: `inactive` when it went live, `draft` when it never did. */
    public function restoreTarget(bool $everLive): string
    {
        return $everLive ? self::INACTIVE : self::DRAFT;
    }
}
