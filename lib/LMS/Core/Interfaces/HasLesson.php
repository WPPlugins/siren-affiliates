<?php

namespace Siren\LMS\Core\Interfaces;

use Siren\LMS\Core\Models\Lesson;

interface HasLesson
{
    public function getLesson(): Lesson;
}