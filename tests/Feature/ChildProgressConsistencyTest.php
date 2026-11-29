<?php

namespace Tests\Feature;

use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Enums\DifficultyLevel;
use App\Enums\ExerciseTypeEnum;
use App\Enums\RewardTargetEnum;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use App\Models\LearningExercise;
use App\Models\LearningGoal;
use App\Models\LearningLesson;
use App\Models\LearningPlan;
use App\Models\Reward;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * F7: the dashboard, the app progress report and the rewards screen show the same progress,
 * and adding content to a finished lesson reopens it.
 */
class ChildProgressConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private Child $child;

    private LearningPlan $plan;

    private LearningGoal $goal;

    private LearningLesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parent = User::factory()->create();
        $this->child = Child::factory()->create(['parent_id' => $this->parent->id, 'autism_level' => AutismLevelEnum::MILD]);

        $this->plan = LearningPlan::create([
            'name' => ['en' => 'Plan', 'ar' => 'Plan'],
            'autism_level' => AutismLevelEnum::MILD,
            'weekly_sessions_count' => 3,
            'phase_duration' => '3 months',
        ]);
        $this->goal = LearningGoal::create(['name' => ['en' => 'Goal', 'ar' => 'Goal'], 'is_locked' => true, 'display_priority' => 1]);
        $this->lesson = LearningLesson::create(['learning_goal_id' => $this->goal->id, 'name' => ['en' => 'Lesson', 'ar' => 'Lesson'], 'is_locked' => true, 'display_priority' => 1]);
        $this->plan->goals()->attach($this->goal);
    }

    public function test_finished_plan_shows_100_percent_everywhere(): void
    {
        $exercise = $this->createExercise();
        $assignment = $this->assignPlan();

        $this->completeExercise($exercise)->assertCreated();

        $this->assertSame(ChildLearningPlanStatusEnum::Completed, $assignment->fresh()->status);
        $this->assertSame(100, $assignment->fresh()->progressPercentage());
        $this->assertAppProgress(100);
    }

    public function test_adding_an_exercise_to_a_finished_lesson_reopens_it_everywhere(): void
    {
        $first = $this->createExercise();
        $assignment = $this->assignPlan();
        $this->completeExercise($first);

        $this->createExercise(2);

        $assignment->refresh();
        $this->assertSame(ChildLearningPlanStatusEnum::InProgress, $assignment->status);
        $this->assertSame(50, $assignment->progressPercentage());
        $this->assertFalse($this->child->completedLessons()->whereKey($this->lesson->id)->exists());
        $this->assertFalse($this->child->completedGoals()->whereKey($this->goal->id)->exists());
        $this->assertAppProgress(50);
    }

    public function test_adding_a_lesson_to_a_finished_goal_reopens_the_plan(): void
    {
        $assignment = $this->assignPlan();
        $this->completeExercise($this->createExercise());

        LearningLesson::create(['learning_goal_id' => $this->goal->id, 'name' => ['en' => 'New', 'ar' => 'New'], 'is_locked' => true, 'display_priority' => 2]);

        $this->assertSame(ChildLearningPlanStatusEnum::InProgress, $assignment->fresh()->status);
        $this->assertFalse($this->child->completedGoals()->whereKey($this->goal->id)->exists());
    }

    public function test_finishing_an_exercise_returns_every_unlocked_reward(): void
    {
        $lessonReward = $this->createReward('+10 stars', RewardTargetEnum::LESSON);
        $planReward = $this->createReward('Plan badge', RewardTargetEnum::PLAN);
        $this->lesson->update(['reward_id' => $lessonReward->id]);
        $this->plan->update(['reward_id' => $planReward->id]);
        $exercise = $this->createExercise();
        $this->assignPlan();

        $response = $this->completeExercise($exercise)->assertCreated();

        $this->assertSame([$lessonReward->id, $planReward->id], array_column($response->json('data.unlocked_rewards'), 'id'));
        $this->assertSame($lessonReward->id, $response->json('data.unlocked_reward.id'));
        $this->assertSame('+10 stars', $response->json('data.unlocked_reward.name'));
    }

    public function test_finishing_an_exercise_without_rewards_returns_none(): void
    {
        $exercise = $this->createExercise();
        $this->createExercise(2);
        $this->assignPlan();

        $this->completeExercise($exercise)
            ->assertCreated()
            ->assertJsonPath('data.unlocked_reward', null)
            ->assertJsonPath('data.unlocked_rewards', []);
    }

    private function assertAppProgress(int $expected): void
    {
        $this->actingAsParent()
            ->getJson("/api/user/children/{$this->child->id}/progress-report")
            ->assertOk()
            ->assertJsonPath('data.progress_percentage', $expected)
            ->assertJsonPath('data.chart_data.0.percentage', $expected);

        $this->actingAsParent()
            ->getJson("/api/user/children/{$this->child->id}/rewards")
            ->assertOk()
            ->assertJsonPath('data.star_journey_percentage', $expected);
    }

    private function completeExercise(LearningExercise $exercise): TestResponse
    {
        return $this->actingAsParent()->postJson('/api/user/exercises/interactions', [
            'child_id' => $this->child->id,
            'learning_exercise_id' => $exercise->id,
            'is_successful' => true,
            'duration_seconds' => 10,
            'trials_count' => 1,
        ]);
    }

    private function actingAsParent(): static
    {
        return $this->actingAs($this->parent, 'sanctum')->actingAs($this->parent, 'user');
    }

    private function assignPlan(): ChildLearningPlan
    {
        return ChildLearningPlan::create([
            'child_id' => $this->child->id,
            'learning_plan_id' => $this->plan->id,
            'status' => ChildLearningPlanStatusEnum::InProgress,
        ]);
    }

    private function createExercise(int $priority = 1): LearningExercise
    {
        return LearningExercise::create([
            'learning_lesson_id' => $this->lesson->id,
            'type' => ExerciseTypeEnum::INSTRUCTIONAL_VIDEO,
            'prompt' => ['en' => 'Watch', 'ar' => 'Watch'],
            'difficulty_level' => DifficultyLevel::LOW,
            'is_locked' => true,
            'max_attempts' => 3,
            'display_priority' => $priority,
            'configuration' => ['video_url' => 'https://example.com/video.mp4'],
        ]);
    }

    private function createReward(string $name, RewardTargetEnum $target): Reward
    {
        return Reward::create([
            'name' => ['en' => $name, 'ar' => $name],
            'type' => 'gif',
            'target_type' => $target,
        ]);
    }
}
