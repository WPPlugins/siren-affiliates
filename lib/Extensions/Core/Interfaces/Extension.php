<?php

namespace Siren\Extensions\Core\Interfaces;

use Siren\Module\Core\Interfaces\Module;

interface Extension extends Module
{
    public function getName(): string;

    public function getDescription(): string;

    public function canActivate(): bool;

    /**
     * @return bool
     */
    public function getIsActive(): bool;

    /**
     * Gets an array of Siren features that this extension supports
     *
     * @return Features::*[]
     */
    public function getSupports(): array;
}