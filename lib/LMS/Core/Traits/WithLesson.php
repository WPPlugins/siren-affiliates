<?php

namespace Siren\LMS\Core\Traits;

use Siren\LMS\Core\Models\Lesson;

trait WithLesson
{

    protected Lesson $lesson;

    public function getLesson(): Lesson
    {
        return $this->lesson;
    }
}