<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Lesson;

interface CanConvertToLesson
{
    /**
     * Converts the implementing instance to a Lesson model.
     *
     * @return Lesson The Lesson model representation.
     */
    public function toLesson(): Lesson;
}