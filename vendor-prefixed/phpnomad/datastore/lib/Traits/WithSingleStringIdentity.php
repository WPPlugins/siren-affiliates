<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Datastore\Traits;

trait WithSingleStringIdentity
{
    protected string $id;

    /**
     * Gets the id
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Gets the int ID.
     *
     * @return array
     */
    public function getIdentity(): array
    {
        return ['id' => $this->getId()];
    }
}