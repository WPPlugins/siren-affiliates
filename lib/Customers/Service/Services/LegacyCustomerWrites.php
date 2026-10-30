<?php

namespace Siren\Customers\Service\Services;

/**
 * Whether Siren is writing the older mapping rows itself, to keep them in
 * step with its customer records.
 *
 * While both are kept, a change to one is copied to the other. The copy of a
 * customer link into the mapping rows must not be copied back, so the link
 * service runs its mapping writes inside {@see during()}, and the mirror
 * leaves alone the writes it sees there.
 */
class LegacyCustomerWrites
{
    private int $depth = 0;

    /**
     * @template T
     * @param callable(): T $write
     * @return T
     */
    public function during(callable $write)
    {
        $this->depth++;

        try {
            return $write();
        } finally {
            $this->depth--;
        }
    }

    public function isWriting(): bool
    {
        return $this->depth > 0;
    }
}
