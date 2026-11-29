<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Factories\Columns;

use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertToColumn;

class PrimaryKeyFactory implements CanConvertToColumn
{
    public function toColumn(): Column
    {
        return new Column('id','BIGINT',null,'AUTO_INCREMENT','PRIMARY KEY');
    }
}