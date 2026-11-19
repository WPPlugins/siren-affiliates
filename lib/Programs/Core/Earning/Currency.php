<?php

namespace Siren\Programs\Core\Earning;

use InvalidArgumentException;

/**
 * A currency code, the one piece of text a How you earn answer carries. It
 * must be three capital letters, so no program, collaborator or note text
 * can ride in it.
 */
final class Currency
{
    public readonly string $code;

    /** @throws InvalidArgumentException When the code isn't three capital letters. */
    public function __construct(string $code)
    {
        $code = strtoupper(trim($code));

        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            throw new InvalidArgumentException('A currency is three letters.');
        }

        $this->code = $code;
    }
}
