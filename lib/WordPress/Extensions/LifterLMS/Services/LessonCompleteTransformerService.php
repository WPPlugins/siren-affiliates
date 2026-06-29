<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Lesson;
use LLMS_Student;
use Siren\LMS\Core\Events\StudentCompletedLesson;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterCourseEducatorsFactory;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterCourseToCourseFactory;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterLessonToLessonFactory;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterStudentToStudentFactory;

class LessonCompleteTransformerService
{
    protected LifterStudentToStudentFactory $studentFactory;
    protected LifterLessonToLessonFactory $lessonFactory;
    protected LifterCourseToCourseFactory $courseFactory;
    private LifterCourseEducatorsFactory $courseEducatorsFactory;

    public function __construct(
        LifterStudentToStudentFactory $studentFactory,
        LifterLessonToLessonFactory   $lessonFactory,
        LifterCourseToCourseFactory   $courseFactory,
        LifterCourseEducatorsFactory  $courseEducatorsFactory

    )
    {
        $this->courseEducatorsFactory = $courseEducatorsFactory;
        $this->studentFactory = $studentFactory;
        $this->lessonFactory = $lessonFactory;
        $this->courseFactory = $courseFactory;
    }

    public function getArgs(int $userId, int $lessonId): StudentCompletedLesson
    {
        $lesson = new LLMS_Lesson($lessonId);
        $course = $lesson->get_course();
        $educators = [];

        if (!is_null($course)) {
            $educators = $this->courseEducatorsFactory->setInput($course)->toEducators();
            $course = $this->courseFactory->setInput($course)->toCourse();
        }

        return new StudentCompletedLesson(
            $this->studentFactory->setInput(new LLMS_Student($userId))->toStudent(),
            $this->lessonFactory->setInput($lesson)->toLesson(),
            $educators,
            $course
        );
    }
}