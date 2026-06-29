<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Student;

interface CanConvertToStudent
{
    /**
     * Converts the implementing object to a Student model instance.
     *
     * @return Student The converted student model.
     */
    public function toStudent(): Student;
}