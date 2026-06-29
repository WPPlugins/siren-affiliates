<?php

namespace Siren\Extensions\Core\Enums;

use Siren\Vendor\PHPNomad\Enum\Traits\Enum;

class Features
{
    use Enum;

    public const Coupons = 'coupons';
    public const Courses = 'courses';
    public const Lessons = 'lessons';
    public const Posts = 'posts';
    public const Renewals = 'renewals';
    public const Forms = 'forms';
    public const ManualOrdering = 'manual_ordering';
}