<?php

namespace Siren\LMS\Core\Traits;

use Siren\LMS\Core\Models\Course;

trait WithCourse
{

    protected Course $course;

    public function getCourse(): Course
    {
        return $this->course;
    }
}