<?php

namespace Siren\Notes\Database\Service\Datastores\NoteVersion;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastore;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * Text handwritten notes used to say.
 *
 * It is a table of its own so that keeping an edit history changes nothing in
 * the `notes` table. A site that updates gets it from `CREATE TABLE IF NOT
 * EXISTS` ({@see \Siren\Notes\Database\Service\Installer}), and no column sync
 * runs on `notes` for it. On Siren Cloud its `orgId` column is how an
 * organization's erasure finds it ({@see \Siren\SaaS\Privacy\OrgEraser}).
 */
class NoteVersionsTable extends Table
{
    use HasTenantColumns;

    /** One version for each text a note said. Of two edits that replace the same text, the second is refused. */
    public const REPLACES_INDEX = NoteVersionDatastore::REPLACES_INDEX;

    public function __construct(
        HasLocalDatabasePrefix $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider $charsetProvider,
        HasCollateProvider $collateProvider,
        TableSchemaService $tableSchemaService,
        TenantColumnProvider $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'note_versions';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'noteversions';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('noteId', 'BIGINT', null, 'NOT NULL'),
            new Column('body', 'TEXT', null, 'NOT NULL'),
            // The member who wrote this text. Their record supplies who they are when it is shown.
            new Column('memberId', 'BIGINT', null, 'NULL'),
            new Column('writtenDate', 'TIMESTAMP', null, 'NULL DEFAULT NULL'),
            // Which text this was, as its date and words, hashed. Empty on a
            // version that no edit replaced, such as a deleted note's last text.
            new Column('replaces', 'CHAR', [40], 'NULL DEFAULT NULL'),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['noteId'], 'noteIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['noteId', 'replaces']), self::REPLACES_INDEX, 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'note_version';
    }
}
