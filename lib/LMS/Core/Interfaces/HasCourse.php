<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Course;

interface HasCourse
{
    public function getCourse(): Course;
}