<?php

namespace Siren\Utilities\Core\Traits;

/**
 * The fill guard every piece registry service shares, in notifications and rule triggers.
 *
 * A registry fills the first time anything reads it, by broadcasting its
 * initiated event to every handler, and then holds what they registered.
 *
 * - It fills once. Later reads use what the handlers registered.
 * - A handler that throws leaves it unfilled, so the next read asks every
 *   handler again and fails the same way, rather than reading a registry
 *   that is missing pieces.
 * - A read made while the handlers run throws, since the registry is not
 *   complete yet.
 * - A registry whose handlers never registered any of its core pieces logs
 *   an error once it fills. That happens when the core handler never ran,
 *   such as after a boot-order mistake, and it would otherwise go unseen: no
 *   trigger means no moment sends, and no send policy means every send is
 *   allowed. An extension that deletes a core piece the core handler added
 *   is working as designed, and the code that needs the piece reports it.
 *
 * The class using it has a {@see \PHPNomad\Logger\Interfaces\LoggerStrategy}
 * in `$logger`.
 */
trait FillsPieceRegistryOnce
{
    protected bool $ran = false;

    protected bool $filling = false;

    /**
     * Builds a new registry, broadcasts its initiated event, and keeps the
     * registry once every handler has returned.
     */
    abstract protected function fill(): void;

    /** The registry's name in messages, such as "contact type". */
    abstract protected function registryName(): string;

    /**
     * The ids core registers in this registry.
     *
     * @return list<string>
     */
    abstract protected function coreIds(): array;

    /**
     * Every id the handlers registered while filling, including ids they
     * deleted again.
     *
     * @return list<string>
     */
    abstract protected function registeredIds(): array;

    protected function fillOnce(): void
    {
        if ($this->ran) {
            return;
        }

        if ($this->filling) {
            throw new \LogicException(\esc_html(sprintf('The %s registry was read while its handlers were still filling it.', $this->registryName())));
        }

        $this->filling = true;

        try {
            $this->fill();
            $this->ran = true;
        } finally {
            $this->filling = false;
        }

        $this->reportMissingCore();
    }

    /**
     * Logs an error when no handler registered any of the registry's core
     * pieces, so its core handler never ran.
     */
    protected function reportMissingCore(): void
    {
        $core = $this->coreIds();

        if ($core === [] || array_intersect($core, $this->registeredIds()) !== []) {
            return;
        }

        $this->logger->error(
            sprintf('The %s registry filled without its core pieces, so its core handler never ran.', $this->registryName()),
            ['registry' => $this->registryName(), 'coreIds' => $core, 'ids' => $this->registeredIds()]
        );
    }
}
