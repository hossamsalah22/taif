<?php

namespace App\Models;

use App\Enums\AutismLevelEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Translatable\HasTranslations;

class LearningPlan extends Model
{
    use HasFactory, HasTranslations;

    public $translatable = ['name'];

    protected $fillable = [
        'name',
        'weekly_sessions_count',
        'phase_duration',
        'max_daily_goals',
        'max_daily_lessons',
        'max_daily_exercises',
        'autism_level',
        'is_active',
        'reward_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'autism_level' => AutismLevelEnum::class,
    ];

    public function goals()
    {
        return $this->belongsToMany(LearningGoal::class, 'learning_goal_learning_plan')
            ->withPivot('display_priority')
            ->withTimestamps()
            ->orderBy('learning_goals.display_priority');
    }

    public function reward()
    {
        return $this->belongsTo(Reward::class);
    }

    public function childLearningPlans()
    {
        return $this->hasMany(ChildLearningPlan::class);
    }

    /**
     * What is missing before a child can go through the plan from start to end: goals, lessons in every goal
     * and exercises in every lesson. Empty when the plan is ready to assign.
     *
     * @return list<string>
     */
    public function contentProblems(): array
    {
        return once(fn (): array => $this->findContentProblems());
    }

    /**
     * @return list<string>
     */
    private function findContentProblems(): array
    {
        $goals = $this->goals()->with(['lessons' => fn ($query) => $query->withCount('exercises')])->get();

        if ($goals->isEmpty()) {
            return [__('The plan has no goals.')];
        }

        $problems = [];

        foreach ($goals as $goal) {
            if ($goal->lessons->isEmpty()) {
                $problems[] = __('Goal ":goal" has no lessons.', ['goal' => $goal->name]);

                continue;
            }

            foreach ($goal->lessons as $lesson) {
                if ($lesson->exercises_count === 0) {
                    $problems[] = __('Lesson ":lesson" in goal ":goal" has no exercises.', ['lesson' => $lesson->name, 'goal' => $goal->name]);
                }
            }
        }

        return $problems;
    }

    public function isReadyToAssign(): bool
    {
        return $this->contentProblems() === [];
    }

    /**
     * Copies the plan with its settings and links the copy to the same goals in the same order.
     * Goals are shared content, so the copy points at them instead of duplicating them.
     * Children assigned to the original are not carried over.
     */
    public function duplicate(): self
    {
        return DB::transaction(function (): self {
            $copy = $this->replicate(['goals_count', 'child_learning_plans_count']);
            $copy->setTranslations('name', collect($this->getTranslations('name'))
                ->map(fn (string $name, string $locale): string => $name.' ('.__('Copy', locale: $locale).')')
                ->all());
            $copy->save();

            $copy->goals()->attach($this->goals()->get()->mapWithKeys(fn (LearningGoal $goal): array => [
                $goal->id => ['display_priority' => $goal->pivot->display_priority],
            ])->all());

            return $copy;
        });
    }

    /**
     * Label used wherever a plan is picked, so two plans with the same name can be told apart.
     */
    public function selectionLabel(): string
    {
        return '#'.$this->id.' · '.$this->name.' · '.AutismLevelEnum::label($this->autism_level);
    }
}
