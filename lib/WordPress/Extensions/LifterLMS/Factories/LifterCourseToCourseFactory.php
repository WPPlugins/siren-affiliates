<?php

namespace Siren\WordPress\Extensions\LifterLMS\Factories;

use LLMS_Course;
use Siren\LMS\Core\Interfaces\CanConvertToCourse;
use Siren\LMS\Core\Models\Course;

class LifterCourseToCourseFactory implements CanConvertToCourse
{
    protected LLMS_Course $input;

    /**
     * @param LLMS_Course $input
     * @return $this
     */
    public function setInput(LLMS_Course $input)
    {
        $this->input = $input;
        return $this;
    }

    public function toCourse(): Course
    {
        return new Course($this->input->get('id'));
    }
}