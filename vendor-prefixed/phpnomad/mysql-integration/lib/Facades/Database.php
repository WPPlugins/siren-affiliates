<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Facades;

use Siren\Vendor\PHPNomad\Facade\Abstracts\Facade;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy as QueryStrategyInterface;
use Siren\Vendor\PHPNomad\Singleton\Traits\WithInstance;

class Database extends Facade
{
    use WithInstance;

    public static function parse(string $query, ...$args)
    {
        return static::instance()->getContainedInstance()->parse($query, ...$args);
    }

    public static function query(string $query)
    {
        return static::instance()->getContainedInstance()->query($query);
    }

    protected function abstractInstance(): string
    {
        return QueryStrategyInterface::class;
    }
}