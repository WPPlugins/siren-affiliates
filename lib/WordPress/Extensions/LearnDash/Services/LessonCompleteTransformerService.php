<?php

namespace Siren\WordPress\Extensions\LearnDash\Services;

use WP_Post;
use WP_User;
use Siren\LMS\Core\Events\StudentCompletedLesson;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashCourseEducatorsFactory;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashCourseToCourseFactory;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashLessonToLessonFactory;
use Siren\WordPress\Extensions\LearnDash\Factories\LearnDashStudentToStudentFactory;

/**
 * Transforms a LearnDash lesson completion into a Siren StudentCompletedLesson event.
 *
 * Receives the $data array from the learndash_lesson_completed hook:
 * ['user' => WP_User, 'course' => WP_Post, 'lesson' => WP_Post, 'progress' => [...]]
 *
 * @see \Siren\WordPress\Extensions\LifterLMS\Services\LessonCompleteTransformerService
 */
class LessonCompleteTransformerService
{
    protected LearnDashStudentToStudentFactory $studentFactory;
    protected LearnDashLessonToLessonFactory $lessonFactory;
    protected LearnDashCourseToCourseFactory $courseFactory;
    protected LearnDashCourseEducatorsFactory $courseEducatorsFactory;

    public function __construct(
        LearnDashStudentToStudentFactory $studentFactory,
        LearnDashLessonToLessonFactory   $lessonFactory,
        LearnDashCourseToCourseFactory   $courseFactory,
        LearnDashCourseEducatorsFactory  $courseEducatorsFactory
    ) {
        $this->courseEducatorsFactory = $courseEducatorsFactory;
        $this->studentFactory = $studentFactory;
        $this->lessonFactory = $lessonFactory;
        $this->courseFactory = $courseFactory;
    }

    /**
     * Creates a StudentCompletedLesson event from the learndash_lesson_completed hook data.
     *
     * @param array{user: WP_User, course: WP_Post, lesson: WP_Post, progress: array} $data Hook data.
     * @return StudentCompletedLesson
     */
    public function getArgs(array $data): StudentCompletedLesson
    {
        /** @var WP_User $user */
        $user = $data['user'];
        /** @var WP_Post $lesson */
        $lesson = $data['lesson'];
        /** @var WP_Post|null $coursePost */
        $coursePost = $data['course'] ?? null;

        $course = null;
        $educators = [];

        if ($coursePost) {
            $educators = $this->courseEducatorsFactory->setInput($coursePost)->toEducators();
            $course = $this->courseFactory->setInput($coursePost)->toCourse();
        }

        return new StudentCompletedLesson(
            $this->studentFactory->setInput($user)->toStudent(),
            $this->lessonFactory->setInput($lesson)->toLesson(),
            $educators,
            $course
        );
    }
}
