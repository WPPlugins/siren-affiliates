<?php

namespace Siren\Engagements\Database\Service\Services;

use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Interfaces\ColumnAdditionStrategy;
use Siren\Engagements\Core\Interfaces\TriggerTypeColumn;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementsTable;
use Throwable;

/**
 * The `triggerType` column on this site's engagements table.
 *
 * Adding it is tried on activation, on each version change, and once a day on
 * WordPress ({@see \Siren\WordPress\Integration\Listeners\ScheduleTriggerTypeColumnRetry}).
 * A site whose database refuses logs one warning for each try, which is at most
 * about one a day. Until the column exists, engagements open without a type.
 */
class StoredTriggerTypeColumn implements TriggerTypeColumn
{
    private const COLUMN = 'triggerType';

    private ?bool $present = null;

    public function __construct(
        protected ColumnAdditionStrategy $columns,
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected EngagementsTable $table,
        protected LoggerStrategy $logger
    ) {
    }

    /** @inheritDoc */
    public function isPresent(): bool
    {
        if ($this->present !== null) {
            return $this->present;
        }

        try {
            return $this->present = $this->columns->hasColumn($this->table->getName(), self::COLUMN);
        } catch (Throwable) {
            // A failed read is no answer, so this request asks again next time.
            return false;
        }
    }

    /** @inheritDoc */
    public function add(): void
    {
        $this->present = null;

        if ($this->isPresent()) {
            return;
        }

        try {
            $this->columns->addColumn($this->table->getName(), self::COLUMN, $this->definition());
            $this->present = true;
        } catch (Throwable $e) {
            // Two requests can try at once, and the slower one is refused
            // because the other one added it.
            $this->present = null;

            if (!$this->isPresent()) {
                $this->logger->warning(
                    'Siren could not add the triggerType column to its engagements table. Engagements keep '
                    . 'working without a type, and Siren will try again. ' . $e->getMessage()
                );
            }
        }
    }

    /**
     * The type and attributes the table declares for the column, so a site that
     * adds it later matches a site that was created with it.
     */
    private function definition(): string
    {
        foreach ($this->table->getColumns() as $column) {
            if ($column->getName() === self::COLUMN) {
                return $this->sqlFor($column);
            }
        }

        throw new \LogicException(\esc_html('The engagements table declares no ' . self::COLUMN . ' column.'));
    }

    private function sqlFor(Column $column): string
    {
        $arguments = $column->getTypeArgs();
        $type = $column->getType() . (empty($arguments) ? '' : '(' . implode(',', $arguments) . ')');

        return trim($type . ' ' . implode(' ', $column->getAttributes()));
    }
}
