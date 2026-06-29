<?php

namespace Siren\WordPress\Extensions\LearnDash\Services;

use WP_Post;
use WP_User;
use Siren\LMS\Core\Events\StudentCompletedCourse;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashCourseEducatorsFactory;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashCourseToCourseFactory;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashStudentToStudentFactory;

/**
 * Transforms a LearnDash course completion into a Siren StudentCompletedCourse event.
 *
 * Receives the $data array from the learndash_course_completed hook:
 * ['user' => WP_User, 'course' => WP_Post, 'progress' => [...]]
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Services\CourseCompleteTransformerService
 */
class CourseCompleteTransformerService
{
    protected LearnDashStudentToStudentFactory $studentFactory;
    protected LearnDashCourseToCourseFactory $courseFactory;
    protected LearnDashCourseEducatorsFactory $educatorsFactory;

    public function __construct(
        LearnDashStudentToStudentFactory $studentFactory,
        LearnDashCourseToCourseFactory   $courseFactory,
        LearnDashCourseEducatorsFactory  $educatorsFactory
    ) {
        $this->educatorsFactory = $educatorsFactory;
        $this->studentFactory = $studentFactory;
        $this->courseFactory = $courseFactory;
    }

    /**
     * Creates a StudentCompletedCourse event from the learndash_course_completed hook data.
     *
     * @param array{user: WP_User, course: WP_Post, progress: array} $data Hook data.
     * @return StudentCompletedCourse
     */
    public function getArgs(array $data): StudentCompletedCourse
    {
        /** @var WP_User $user */
        $user = $data['user'];
        /** @var WP_Post $course */
        $course = $data['course'];

        return new StudentCompletedCourse(
            $this->studentFactory->setInput($user)->toStudent(),
            $this->courseFactory->setInput($course)->toCourse(),
            $this->educatorsFactory->setInput($course)->toEducators()
        );
    }
}
