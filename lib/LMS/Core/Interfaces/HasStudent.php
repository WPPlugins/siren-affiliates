<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Student;

interface HasStudent
{
    public function getStudent(): Student;
}