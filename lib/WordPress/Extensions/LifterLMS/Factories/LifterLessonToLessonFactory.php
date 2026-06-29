<?php

namespace Siren\WordPress\Extensions\LifterLMS\Factories;

use LLMS_Lesson;
use Siren\LMS\Core\Interfaces\CanConvertToLesson;
use Siren\LMS\Core\Models\Lesson;

class LifterLessonToLessonFactory implements CanConvertToLesson
{
    protected LLMS_Lesson $input;

    /**
     * @param LLMS_Lesson $input
     * @return $this
     */
    public function setInput(LLMS_Lesson $input)
    {
        $this->input = $input;
        return $this;
    }

    public function toLesson(): Lesson
    {
        return new Lesson($this->input->get('id'));
    }
}