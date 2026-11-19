<?php

namespace Siren\EmailConfirmations\Service\Datastores\ConfirmationWindow;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * Founders who started before confirming their email address, one row each
 * until they confirm it.
 *
 * Not tenant-scoped: the row is written during signup and read during
 * sign-in and refresh, before a session names an org. The organization is an
 * ordinary `orgId` column, which is how {@see \Siren\SaaS\Privacy\OrgEraser}
 * finds these rows and erases them with the organization.
 *
 * `userId` is unique, since signup refuses an address that already has an
 * account, so a person founds at most one org this way.
 *
 * A row can outlive its organization by one case: when the erase went ahead
 * and the login's delete was refused, the row stays with `createdLoginId` so
 * the sweep can retry the delete. `loginConfirmedAtErase` then says whether
 * the login's address was confirmed when the account was erased, since only
 * someone using the login can confirm it after that.
 * {@see \Siren\SaaS\Users\UnconfirmedAccounts\UnconfirmedAccountSweep}
 */
class ConfirmationWindowsTable extends Table
{
    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'email_confirmation_windows';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'ecw';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        return '3';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('userId', 'BIGINT', [20], 'NOT NULL'),
            new Column('orgId', 'BIGINT', [20], 'NOT NULL'),
            // Unix timestamps, like the signup conversions beside it. openedAt
            // is signup, except after support reopens a closed account, when
            // it moves to seven days before the reopening, so the account
            // still has an end date. reopen-org logs the original date first.
            new Column('openedAt', 'BIGINT', [20], 'NOT NULL'),
            new Column('warnedAt', 'BIGINT', [20], 'NULL DEFAULT NULL'),
            // The identity authority's id for the login this signup created.
            // NULL means the signup did not create one, or nothing proves it
            // did, and the sweep then leaves the login alone. An id, never an
            // address, so the row can outlive the erase while the login's
            // delete is retried.
            new Column('createdLoginId', 'VARCHAR', [191], 'NULL DEFAULT NULL'),
            // Set only on a row kept to retry the login's delete: 1 when the
            // login's address was confirmed when the account was erased.
            new Column('loginConfirmedAtErase', 'TINYINT', [1], 'NOT NULL DEFAULT 0'),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['userId'], 'userIdUnique', 'UNIQUE'),
            new Index(['orgId'], 'orgIdIndex', 'INDEX'),
            new Index(['openedAt'], 'openedAtIndex', 'INDEX'),
        ];
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'email_confirmation_window';
    }
}
