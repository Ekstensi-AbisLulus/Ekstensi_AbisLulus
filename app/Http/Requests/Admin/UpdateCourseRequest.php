<?php

namespace App\Http\Requests\Admin;

use App\Models\Course;

class UpdateCourseRequest extends StoreCourseRequest
{
    public function authorize(): bool
    {
        $course = $this->route('course');

        return $course instanceof Course
            && ($this->user()?->can('update', $course) ?? false);
    }
}
