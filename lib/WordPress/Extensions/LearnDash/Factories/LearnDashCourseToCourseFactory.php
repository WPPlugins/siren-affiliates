<?php

namespace Siren\WordPress\Extensions\LearnDash\Factories;

use WP_Post;
use Siren\LMS\Core\Interfaces\CanConvertToCourse;
use Siren\LMS\Core\Models\Course;

/**
 * Converts a LearnDash course WP_Post into a Siren Course model.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Factories\LifterCourseToCourseFactory
 */
class LearnDashCourseToCourseFactory implements CanConvertToCourse
{
    protected WP_Post $input;

    /**
     * @param WP_Post $input The LearnDash course post.
     * @return $this
     */
    public function setInput(WP_Post $input): self
    {
        $this->input = $input;
        return $this;
    }

    public function toCourse(): Course
    {
        return new Course($this->input->ID);
    }
}
