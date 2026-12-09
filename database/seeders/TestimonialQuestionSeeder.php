<?php

namespace Database\Seeders;

use App\Models\TestimonialQuestion;
use Illuminate\Database\Seeder;

class TestimonialQuestionSeeder extends Seeder
{
    public function run(): void
    {
        TestimonialQuestion::ensureDefault();
    }
}
