<?php

namespace Siren\EngineActivity\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

/**
 * Where an engagement or metric row came from, for billing purposes.
 *
 * Siren Cloud bills on engine activity — work the org's programs generated.
 * Rows copied in from a WordPress site during a migration are history, not
 * fresh engine work, so they must never land on an invoice. The live meter
 * already ignores them by construction (an import broadcasts no engine event),
 * but the audit-grade month-close recount reads the source tables directly and
 * would otherwise re-include them. It excludes {@see self::Migration} to stay
 * consistent with the meter.
 *
 * The `source` column defaults to {@see self::Engine} at the database level, so
 * every organically-produced row carries it without the engine writing it
 * explicitly; only the migration import stamps {@see self::Migration}.
 *
 * @see \Siren\EngineActivity\Service\Services\EngineActivityReportService
 * @see \Siren\Migration\Service\Services\MigrationImportService
 */
class ActivitySource
{
    use Enum;

    /** Produced by the org's engine — billable. */
    public const Engine = 'engine';

    /** Copied in from a prior site during migration — never billed. */
    public const Migration = 'migration';
}
