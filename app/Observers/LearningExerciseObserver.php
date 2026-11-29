<?php

namespace App\Observers;

use App\Models\LearningExercise;
use App\Services\LearningProgressService;

class LearningExerciseObserver
{
    public function __construct(private LearningProgressService $progress) {}

    /**
     * Children who had finished the lesson now have a new exercise to do.
     */
    public function created(LearningExercise $learningExercise): void
    {
        if ($learningExercise->lesson) {
            $this->progress->reopenLesson($learningExercise->lesson);
        }
    }
}
