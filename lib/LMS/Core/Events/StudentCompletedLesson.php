<?php

namespace Siren\LMS\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\LMS\Core\Interfaces\HasEducators;
use Siren\LMS\Core\Interfaces\HasLesson;
use Siren\LMS\Core\Interfaces\HasStudent;
use Siren\LMS\Core\Models\Course;
use Siren\LMS\Core\Models\Lesson;
use Siren\LMS\Core\Models\Student;
use Siren\LMS\Core\Traits\WithEducators;
use Siren\LMS\Core\Traits\WithLesson;
use Siren\LMS\Core\Traits\WithStudent;

class StudentCompletedLesson implements Event, HasStudent, HasLesson, HasEducators
{
    use WithStudent;
    use WithLesson;
    use WithEducators;

    protected ?Course $course;
    protected array $educators;

    public function __construct(Student $student, Lesson $lesson, array $educators, ?Course $course)
    {
        $this->student = $student;
        $this->lesson = $lesson;
        $this->course = $course;
        $this->educators = $educators;
    }

    public function getCourse(): ?Course
    {
        return $this->course;
    }

    public static function getId(): string
    {
        return 'student_completed_lesson';
    }
}