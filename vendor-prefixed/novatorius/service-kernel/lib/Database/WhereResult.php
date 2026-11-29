<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Kernel\Database;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;

class WhereResult
{
    protected array $items;

    public function __construct(array $items)
    {
        $this->items = $items;
    }

    /**
     * @return array
     */
    public function findAll(): array
    {
        return $this->items;
    }

    /**
     * @return mixed
     * @throws RecordNotFoundException
     */
    public function first()
    {
        if (empty($this->items)) {
            throw new RecordNotFoundException('No results found');
        }

        return $this->items[0];
    }

    public function count(): int
    {
        return count($this->items);
    }
}
