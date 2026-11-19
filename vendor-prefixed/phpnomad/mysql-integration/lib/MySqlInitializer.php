<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration;

use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertDatabaseStringToDateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertToDatabaseDateString;
use Siren\Vendor\PHPNomad\Database\Interfaces\ClauseBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder as QueryBuilderInterface;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy as CoreQueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableCreateStrategy as CoreTableCreateStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableDeleteStrategy as CoreTableDeleteStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableExistsStrategy as CoreTableExistsStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy as CoreTableUpdateStrategy;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\MySql\Integration\Adapters\DatabaseDateAdapter;
use Siren\Vendor\PHPNomad\MySql\Integration\Builders\MySqlClauseBuilder;
use Siren\Vendor\PHPNomad\MySql\Integration\Builders\QueryBuilder;
use Siren\Vendor\PHPNomad\MySql\Integration\Strategies\QueryStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Strategies\TableCreateStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Strategies\TableDeleteStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Strategies\TableExistsStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Strategies\TableUpdateStrategy;

class MySqlInitializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            QueryBuilder::class => QueryBuilderInterface::class,
            MySqlClauseBuilder::class => ClauseBuilder::class,
            TableCreateStrategy::class => CoreTableCreateStrategy::class,
            TableDeleteStrategy::class => CoreTableDeleteStrategy::class,
            TableExistsStrategy::class => CoreTableExistsStrategy::class,
            TableUpdateStrategy::class => CoreTableUpdateStrategy::class,
            QueryStrategy::class => CoreQueryStrategy::class,
            DatabaseDateAdapter::class => [
                CanConvertDatabaseStringToDateTime::class,
                CanConvertToDatabaseDateString::class
            ]
        ];
    }
}