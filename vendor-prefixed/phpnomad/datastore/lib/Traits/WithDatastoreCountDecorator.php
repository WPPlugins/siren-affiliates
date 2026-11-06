<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Traits;


use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;

trait WithDatastoreCountDecorator {
    /**
     * @var $datastoreHandler
     */
    /** @inheritDoc */
    public function getEstimatedCount(): int
    {
        return $this->datastoreHandler->getEstimatedCount();
    }

    /** @inheritDoc */
    public function countWhere(array $conditions): int
    {
        return $this->datastoreHandler->countWhere($conditions);
    }
    /** @inheritDoc */
    public function countAndWhere(array $conditions): int
    {
        return $this->datastoreHandler->countAndWhere($conditions);
    }

    /** @inheritDoc */
    public function countOrWhere(array $conditions): int
    {
        return $this->datastoreHandler->countOrWhere($conditions);
    }
}