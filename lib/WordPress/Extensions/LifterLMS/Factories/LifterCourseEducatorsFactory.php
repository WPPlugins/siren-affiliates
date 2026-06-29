<?php

namespace Siren\WordPress\Extensions\LifterLMS\Factories;

use LLMS_Course;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\LMS\Core\Interfaces\CanConvertToEducators;
use Siren\LMS\Core\Models\Educator;

class LifterCourseEducatorsFactory implements CanConvertToEducators
{

    protected LLMS_Course $course;
    protected LifterEducatorFactory $educatorFactory;

    public function __construct(LifterEducatorFactory $lifterEducatorFactory)
    {
        $this->educatorFactory = $lifterEducatorFactory;
    }

    public function setInput(LLMS_Course $course)
    {
        $this->course = $course;

        return $this;
    }

    protected function convertInstructorToEducator(int $id): ?Educator
    {
        $instructor = llms_get_instructor($id);

        if (!$instructor) {
            return null;
        }

        return $this->educatorFactory->setInput($instructor)->toEducator();
    }

    /**
     * Returns the list of educators from the input course.
     *
     * @return array
     */
    public function toEducators(): array
    {
        $instructors = $this->course->get_instructors();

        return Arr::process($instructors)
            ->map(fn($info) => $this->convertInstructorToEducator((int)Arr::get($info, 'id')))
            ->whereNotNull()
            ->toArray();
    }
}