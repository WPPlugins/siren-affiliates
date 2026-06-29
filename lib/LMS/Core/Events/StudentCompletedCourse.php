<?php

namespace Siren\LMS\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\LMS\Core\Interfaces\HasCourse;
use Siren\LMS\Core\Interfaces\HasEducators;
use Siren\LMS\Core\Interfaces\HasStudent;
use Siren\LMS\Core\Models\Course;
use Siren\LMS\Core\Models\Educator;
use Siren\LMS\Core\Models\Student;
use Siren\LMS\Core\Traits\WithCourse;
use Siren\LMS\Core\Traits\WithEducators;
use Siren\LMS\Core\Traits\WithStudent;

class StudentCompletedCourse implements Event, HasStudent, HasCourse, HasEducators
{
    use WithStudent;
    use WithCourse;
    use WithEducators;

    protected Student $student;
    protected Course $course;
    protected array $educators;

    public function __construct(Student $student, Course $course, array $educators)
    {
        $this->student = $student;
        $this->course = $course;
        $this->educators = $educators;
    }

    public function getStudent(): Student
    {
        return $this->student;
    }

    public function getCourse(): Course
    {
        return $this->course;
    }

    /**
     * @return Educator[]
     */
    public function getEducators(): array
    {
        return $this->educators;
    }

    public static function getId(): string
    {
        return 'student_completed_course';
    }
}