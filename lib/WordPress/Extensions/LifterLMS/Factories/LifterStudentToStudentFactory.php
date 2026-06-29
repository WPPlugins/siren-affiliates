<?php

namespace Siren\WordPress\Extensions\LifterLMS\Factories;

use LLMS_Student;
use Siren\LMS\Core\Interfaces\CanConvertToStudent;
use Siren\LMS\Core\Models\Student;

class LifterStudentToStudentFactory implements CanConvertToStudent
{
    protected LLMS_Student $input;

    /**
     * @param LLMS_Student $input
     * @return $this
     */
    public function setInput(LLMS_Student $input)
    {
        $this->input = $input;
        return $this;
    }

    public function toStudent(): Student
    {
        return new Student($this->input->get_id());
    }
}