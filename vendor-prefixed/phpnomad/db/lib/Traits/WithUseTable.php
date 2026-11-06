<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Traits;

namespace Siren\Vendor\PHPNomad\Database\Traits;

use Siren\Vendor\PHPNomad\Database\Interfaces\Table;

trait WithUseTable
{
    /**
     * @var Table
     */
    protected Table $table;

    /** $inheritDoc */
    public function useTable(Table $table)
    {
        $this->table = $table;

        return $this;
    }

}