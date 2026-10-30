<?php

namespace Siren\StoreRecords\Service\Traits;

use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\StoreRecords\Core\Models\MergeSuggestion;

/**
 * The column set and keys every `{kind}MergeSuggestions` table shares, for a
 * table that also uses {@see \Siren\Organizations\Service\Traits\HasTenantColumns}.
 * The rows are {@see MergeSuggestion} records.
 */
trait HasMergeSuggestionColumns
{
    /**
     * @return list<Column>
     */
    protected function mergeSuggestionColumns(): array
    {
        return array_values($this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            // The pair, the lower id first.
            new Column('recordId', 'BIGINT', null, 'NOT NULL'),
            new Column('otherRecordId', 'BIGINT', null, 'NOT NULL'),
            new Column('matchSignal', 'VARCHAR', [MergeSuggestion::SIGNAL_LENGTH], 'NOT NULL'),
            new Column('strength', 'SMALLINT', null, 'NOT NULL DEFAULT 0'),
            new Column('state', 'VARCHAR', [20], "NOT NULL DEFAULT '" . MergeSuggestion::STATE_OPEN . "'"),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]));
    }

    /**
     * One row for each pair, so a pair is suggested once and a dismissal
     * stays. The second index finds a record's suggestions from either side.
     *
     * @return list<Index>
     */
    protected function mergeSuggestionIndices(): array
    {
        return array_values($this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['recordId', 'otherRecordId']), MergeSuggestion::PAIR_KEY_INDEX, 'UNIQUE'),
            new Index(['otherRecordId'], 'otherRecordIndex', 'INDEX'),
        ]));
    }
}
