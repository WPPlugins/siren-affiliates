<?php

namespace Siren\WordPress\Extensions\LearnDash\Factories;

use WP_User;
use Siren\LMS\Core\Interfaces\CanConvertToStudent;
use Siren\LMS\Core\Models\Student;

/**
 * Converts a WordPress user into a Siren Student model.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Factories\LifterStudentToStudentFactory
 */
class LearnDashStudentToStudentFactory implements CanConvertToStudent
{
    protected WP_User $input;

    /**
     * @param WP_User $input The WordPress user representing the student.
     * @return $this
     */
    public function setInput(WP_User $input): self
    {
        $this->input = $input;
        return $this;
    }

    public function toStudent(): Student
    {
        return new Student($this->input->ID);
    }
}
