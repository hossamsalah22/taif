<?php

namespace App\Observers;

use App\Models\LearningLesson;
use App\Services\LearningProgressService;

class LearningLessonObserver
{
    public function __construct(private LearningProgressService $progress) {}

    /**
     * Children who had finished the goal now have a new lesson to do.
     */
    public function created(LearningLesson $learningLesson): void
    {
        if ($learningLesson->goal) {
            $this->progress->reopenGoal($learningLesson->goal);
        }
    }
}
