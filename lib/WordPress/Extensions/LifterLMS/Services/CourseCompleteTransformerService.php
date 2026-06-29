<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use LLMS_Course;
use LLMS_Student;
use Siren\LMS\Core\Events\StudentCompletedCourse;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterCourseEducatorsFactory;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterCourseToCourseFactory;
use Siren\WordPress\Extensions\LifterLMS\Factories\LifterStudentToStudentFactory;

class CourseCompleteTransformerService
{
    protected LifterStudentToStudentFactory $studentFactory;
    protected LifterCourseToCourseFactory $courseFactory;
    protected LifterCourseEducatorsFactory $educatorsFactory;

    public function __construct(
        LifterStudentToStudentFactory $studentFactory,
        LifterCourseToCourseFactory $courseFactory,
        LifterCourseEducatorsFactory $educatorsFactory
    )
    {
        $this->educatorsFactory = $educatorsFactory;
        $this->studentFactory = $studentFactory;
        $this->courseFactory = $courseFactory;
    }

    public function getArgs(int $userId, int $courseId): StudentCompletedCourse
    {
        $course = new LLMS_Course($courseId);

        return new StudentCompletedCourse(
            $this->studentFactory->setInput(new LLMS_Student($userId))->toStudent(),
            $this->courseFactory->setInput($course)->toCourse(),
            $this->educatorsFactory->setInput($course)->toEducators()
        );
    }
}