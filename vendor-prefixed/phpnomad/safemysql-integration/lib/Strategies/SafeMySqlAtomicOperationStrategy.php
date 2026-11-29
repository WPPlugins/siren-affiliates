<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\SafeMySql\Integration\Strategies;

use Siren\Vendor\PHPNomad\Database\Interfaces\AtomicOperationStrategy;
use Siren_Vendor_SafeMySQL as SafeMySQL;

class SafeMySqlAtomicOperationStrategy implements AtomicOperationStrategy
{
    public function __construct(protected SafeMySQL $db)
    {
    }

    /** @inheritDoc */
    public function atomic(callable $operation)
    {
        $this->db->query('START TRANSACTION');

        try {
            $result = $operation();
            $this->db->query('COMMIT');

            return $result;
        } catch (\Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        }
    }
}
