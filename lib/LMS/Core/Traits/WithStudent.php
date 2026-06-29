<?php

namespace Siren\LMS\Core\Traits;

use Siren\LMS\Core\Models\Student;

trait WithStudent
{

    protected Student $student;

    public function getStudent(): Student
    {
        return $this->student;
    }
}