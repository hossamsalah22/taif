<?php

namespace App\Services;

use App\Enums\ChildLearningPlanStatusEnum;
use App\Models\ChildLearningPlan;
use App\Models\LearningGoal;
use App\Models\LearningLesson;
use Illuminate\Support\Facades\DB;

/**
 * Keeps completion in step with the content: when a lesson or goal gets new content, children who had
 * finished it have something new to do, so it is no longer counted as completed.
 * Rewards already earned are kept.
 */
class LearningProgressService
{
    /**
     * A new exercise was added to the lesson.
     */
    public function reopenLesson(LearningLesson $lesson): void
    {
        DB::table('child_completed_lessons')->where('learning_lesson_id', $lesson->id)->delete();

        if ($lesson->goal) {
            $this->reopenGoal($lesson->goal);
        }
    }

    /**
     * A new lesson was added to the goal, or one of its lessons was reopened.
     */
    public function reopenGoal(LearningGoal $goal): void
    {
        DB::table('child_completed_goals')->where('learning_goal_id', $goal->id)->delete();

        ChildLearningPlan::query()
            ->where('status', ChildLearningPlanStatusEnum::Completed)
            ->whereIn('learning_plan_id', $goal->plans()->pluck('learning_plans.id'))
            ->update(['status' => ChildLearningPlanStatusEnum::InProgress]);
    }
}
