<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Iterator\Interfaces;

use Generator;
use Siren\Vendor\Novatorius\Iterator\Exceptions\IteratorException;

/**
 * @template TIteration of mixed
 */
interface CanIterate
{
  /**
   * Returns true if this iterator has more to fetch.
   *
   * @return bool
   */
  public function hasMore(): bool;

  /**
   * @return TIteration[]
   * @throws IteratorException
   */
  public function getNext(): Generator;
}