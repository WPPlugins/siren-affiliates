<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Educator;

interface CanConvertToEducators
{
    /**
     * Converts the implementing object to an array of Educator model instances.
     *
     * @return Educator[] An array of educator models.
     */
    public function toEducators(): array;
}