<?php

namespace Siren\WordPress\Extensions\LearnDash\Factories;

use WP_Post;
use Siren\LMS\Core\Interfaces\CanConvertToEducators;
use Siren\LMS\Core\Models\Educator;

/**
 * Converts a LearnDash course into an array of Siren Educator models.
 *
 * In LearnDash, the course post author is treated as the primary instructor.
 * This can be extended to support group leaders or co-instructor plugins.
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Factories\LifterCourseEducatorsFactory
 */
class LearnDashCourseEducatorsFactory implements CanConvertToEducators
{
    protected WP_Post $course;
    protected LearnDashEducatorFactory $educatorFactory;

    public function __construct(LearnDashEducatorFactory $educatorFactory)
    {
        $this->educatorFactory = $educatorFactory;
    }

    /**
     * @param WP_Post $course The LearnDash course post.
     * @return $this
     */
    public function setInput(WP_Post $course): self
    {
        $this->course = $course;
        return $this;
    }

    /**
     * Returns the list of educators for the course.
     *
     * Uses the course post author as the primary instructor.
     *
     * @return Educator[]
     */
    public function toEducators(): array
    {
        $authorId = (int) $this->course->post_author;

        if (!$authorId) {
            return [];
        }

        return [$this->educatorFactory->setInput($authorId)->toEducator()];
    }
}
