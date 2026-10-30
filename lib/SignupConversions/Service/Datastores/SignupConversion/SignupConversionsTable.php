<?php

namespace Siren\SignupConversions\Service\Datastores\SignupConversion;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * Self-serve signups and whether each has been reported as complete.
 *
 * Not tenant-scoped: the row is written during signup and claimed during
 * sign-in, before a session names an org. The organization is an ordinary
 * `orgId` column, which is how {@see \Siren\SaaS\Privacy\OrgEraser} finds
 * these rows and erases them with the organization.
 *
 * `userId` is unique. Signup refuses an address that already has an account,
 * so a person founds at most one org through it, and a second row for the
 * same founder could only report the same signup twice.
 */
class SignupConversionsTable extends Table
{
    /** The longest outcome stored. */
    public const OUTCOME_LENGTH = 32;

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'signup_conversions';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'scv';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        return '1';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('orgId', 'BIGINT', [20], 'NOT NULL'),
            new Column('userId', 'BIGINT', [20], 'NOT NULL'),
            // JSON. No email, code or token ever goes in here.
            new Column('attribution', 'TEXT', null, 'NOT NULL'),
            // Unix timestamps, like the terms acceptances beside it.
            new Column('createdAt', 'BIGINT', [20], 'NOT NULL'),
            new Column('claimedAt', 'BIGINT', [20], 'NULL DEFAULT NULL'),
            new Column('outcome', 'VARCHAR', [self::OUTCOME_LENGTH], 'NULL DEFAULT NULL'),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['userId'], 'userIdUnique', 'UNIQUE'),
            new Index(['orgId'], 'orgIdIndex', 'INDEX'),
        ];
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'signup_conversion';
    }
}
