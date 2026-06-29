<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Educator;

interface CanConvertToEducator
{
    /**
     * Converts the implementing instance to an Educator model.
     *
     * @return Educator The Educator model representation.
     */
    public function toEducator(): Educator;
}