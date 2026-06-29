<?php

namespace Siren\WordPress\Extensions\LearnDash\Factories;

use WP_Post;
use Siren\LMS\Core\Interfaces\CanConvertToLesson;
use Siren\LMS\Core\Models\Lesson;

/**
 * Converts a LearnDash lesson WP_Post into a Siren Lesson model.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Factories\LifterLessonToLessonFactory
 */
class LearnDashLessonToLessonFactory implements CanConvertToLesson
{
    protected WP_Post $input;

    /**
     * @param WP_Post $input The LearnDash lesson post.
     * @return $this
     */
    public function setInput(WP_Post $input): self
    {
        $this->input = $input;
        return $this;
    }

    public function toLesson(): Lesson
    {
        return new Lesson($this->input->ID);
    }
}
