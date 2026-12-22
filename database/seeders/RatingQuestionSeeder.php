<?php

namespace Database\Seeders;

use App\Models\RatingQuestion;
use Illuminate\Database\Seeder;

class RatingQuestionSeeder extends Seeder
{
    public function run(): void
    {
        RatingQuestion::ensureDefault();
    }
}
