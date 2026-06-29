<?php

namespace Siren\Components\Service\Services;

use Siren\Vendor\PHPNomad\Utils\Processors\ArrayProcessor;

/**
 * Sorts items based on positioning rules where items can be placed:
 * - After a specific item (by identifier string)
 * - At the end (null position)
 */
class PositionedItemSorter
{
    /**
     * Sorts an array of items based on their positioning rules.
     * 
     * @param array $items Array of items to sort
     * @param callable $getPosition Callback that returns the position for an item (string|null)
     * @param callable $getIdentifier Callback that returns the unique identifier for an item
     * @return array Sorted array of items
     */
    public function sort(array $items, callable $getPosition, callable $getIdentifier): array
    {
        if (empty($items)) {
            return [];
        }

        // Group items by position type using ArrayProcessor
        $grouped = (new ArrayProcessor($items))
            ->reduce(function(array $acc, $item) use ($getPosition) {
                $position = $getPosition($item);
                
                if (is_string($position)) {
                    $acc['after'][$position][] = $item;
                } else {
                    $acc['end'][] = $item;
                }
                
                return $acc;
            }, [
                'after' => [],
                'end' => []
            ])
            ->toArray();

        // Build ordered list
        $ordered = [];

        // Add end items (items with no positioning requirement)
        foreach ($grouped['end'] as $item) {
            $ordered[] = $item;
            $this->addItemsAfter($ordered, $grouped['after'], $getIdentifier($item), $getIdentifier);
        }

        return $ordered;
    }

    /**
     * Recursively adds items that should appear after a specific item.
     * 
     * @param array $ordered Reference to the ordered array being built
     * @param array $afterItems Reference to the map of identifier => items[]
     * @param string $afterIdentifier The identifier to check for dependent items
     * @param callable $getIdentifier Callback to get an item's identifier
     * @return void
     */
    protected function addItemsAfter(array &$ordered, array &$afterItems, string $afterIdentifier, callable $getIdentifier): void
    {
        if (isset($afterItems[$afterIdentifier])) {
            foreach ($afterItems[$afterIdentifier] as $item) {
                $ordered[] = $item;
                // Recursively add any items that should come after this one
                $this->addItemsAfter($ordered, $afterItems, $getIdentifier($item), $getIdentifier);
            }
            unset($afterItems[$afterIdentifier]);
        }
    }
}
