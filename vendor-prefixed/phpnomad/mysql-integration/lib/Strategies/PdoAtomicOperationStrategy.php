<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\MySql\Integration\Strategies;

use Siren\Vendor\PHPNomad\Database\Interfaces\AtomicOperationStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Connections\PdoConnection;

class PdoAtomicOperationStrategy implements AtomicOperationStrategy
{
    public function __construct(protected PdoConnection $connection)
    {
    }

    /** @inheritDoc */
    public function atomic(callable $operation)
    {
        $pdo = $this->connection->pdo();
        $pdo->beginTransaction();

        try {
            $result = $operation();
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }
}
