<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

interface HasUsableTable
{
    /**
     * Specifies the table that should be used.
     *
     * @param Table $table
     * @return $this
     */
    public function useTable(Table $table);
}