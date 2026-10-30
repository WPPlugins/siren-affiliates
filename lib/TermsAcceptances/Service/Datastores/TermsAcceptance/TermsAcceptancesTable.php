<?php

namespace Siren\TermsAcceptances\Service\Datastores\TermsAcceptance;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;

/**
 * Who accepted which version of Siren Cloud's legal pages, when, for which
 * organization.
 *
 * Not tenant-scoped: sign-up and invites write here before the person has a
 * session. The organization is an ordinary `orgId` column, which is also how
 * {@see \Siren\SaaS\Privacy\OrgEraser} finds these rows and erases them with
 * the organization.
 */
class TermsAcceptancesTable extends Table
{
    /** The longest version string stored. */
    public const VERSION_LENGTH = 64;

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'terms_acceptances';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'tac';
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
            new Column('context', 'VARCHAR', [32], 'NOT NULL'),
            // Null when only the Privacy Policy was accepted (collaborators).
            new Column('termsVersion', 'VARCHAR', [self::VERSION_LENGTH], 'NULL DEFAULT NULL'),
            new Column('privacyVersion', 'VARCHAR', [self::VERSION_LENGTH], 'NOT NULL'),
            // Unix timestamp, like the invite tables beside it.
            new Column('acceptedAt', 'BIGINT', [20], 'NOT NULL'),
        ];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return [
            new Index(['orgId'], 'orgIdIndex', 'INDEX'),
            new Index(['userId'], 'userIdIndex', 'INDEX'),
        ];
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'terms_acceptance';
    }
}
