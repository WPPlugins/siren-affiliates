<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Course;

interface CanConvertToCourse
{
    /**
     * Converts the implementing object to a Course model instance.
     *
     * @return Course The converted course model.
     */
    public function toCourse(): Course;
}