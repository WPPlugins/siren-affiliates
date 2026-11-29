<?php

namespace Siren\Conversions\Core\Services;

/**
 * Whether the conversion being made is a manager's credit by hand, which no
 * sale rule judges (docs/architecture/enrollers-own-purchases.md, section 2).
 *
 * A manager who credits a sale to a collaborator by hand has decided who
 * earns it, the buyer included. Manual attribution runs its conversion
 * inside {@see run()}, and the sale rules leave every engagement in place
 * while it is set. The pattern is {@see TestSaleContext}'s.
 *
 * The context lives for the work it wraps. The container shares one
 * instance, so the service that credits the sale and the rule that reads it
 * agree.
 */
class OwnPurchaseExemption
{
    /** How many run() calls are running. */
    protected int $depth = 0;

    /**
     * Runs work with the sale rules off, then puts the previous state back.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function run(callable $work): mixed
    {
        $this->depth++;

        try {
            return $work();
        } finally {
            $this->depth--;
        }
    }

    /**
     * Whether a manager's credit by hand is being made.
     */
    public function isActive(): bool
    {
        return $this->depth > 0;
    }
}
