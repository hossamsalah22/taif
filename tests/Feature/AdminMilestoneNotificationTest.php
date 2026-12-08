<?php

namespace Tests\Feature;

use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Enums\DifficultyLevel;
use App\Enums\ExerciseTypeEnum;
use App\Filament\Resources\Children\ChildResource;
use App\Models\Admin;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use App\Models\LearningExercise;
use App\Models\LearningGoal;
use App\Models\LearningLesson;
use App\Models\LearningPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Item 9: dashboard notifications are written in Arabic whatever language the parent app uses,
 * and open the page they are about.
 */
class AdminMilestoneNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_milestone_notification_is_arabic_and_links_to_the_child_progress(): void
    {
        $admin = Admin::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'phone' => '500000001',
            'password' => 'password',
            'is_active' => true,
        ]);
        $parent = User::factory()->create();
        $child = Child::factory()->create(['parent_id' => $parent->id, 'name' => 'Omar', 'autism_level' => AutismLevelEnum::MILD]);

        $plan = LearningPlan::create([
            'name' => ['en' => 'Speech plan', 'ar' => 'خطة النطق'],
            'autism_level' => AutismLevelEnum::MILD,
            'weekly_sessions_count' => 3,
            'phase_duration' => '3 months',
        ]);
        $goal = LearningGoal::create(['name' => ['en' => 'Goal', 'ar' => 'هدف'], 'is_locked' => true, 'display_priority' => 1]);
        $lesson = LearningLesson::create(['learning_goal_id' => $goal->id, 'name' => ['en' => 'Colors', 'ar' => 'الألوان'], 'is_locked' => true, 'display_priority' => 1]);
        $plan->goals()->attach($goal);
        ChildLearningPlan::create(['child_id' => $child->id, 'learning_plan_id' => $plan->id, 'status' => ChildLearningPlanStatusEnum::InProgress]);

        $exercise = LearningExercise::create([
            'learning_lesson_id' => $lesson->id,
            'type' => ExerciseTypeEnum::INSTRUCTIONAL_VIDEO,
            'prompt' => ['en' => 'Watch', 'ar' => 'شاهد'],
            'difficulty_level' => DifficultyLevel::LOW,
            'is_locked' => true,
            'max_attempts' => 3,
            'display_priority' => 1,
            'configuration' => ['video_url' => 'https://example.com/video.mp4'],
        ]);

        $this->actingAs($parent, 'sanctum')->actingAs($parent, 'user')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/user/exercises/interactions', [
                'child_id' => $child->id,
                'learning_exercise_id' => $exercise->id,
                'is_successful' => true,
                'duration_seconds' => 10,
                'trials_count' => 1,
            ])
            ->assertCreated();

        $notification = $admin->notifications()->sole();
        $data = $notification->data;

        $this->assertSame('إنجاز جديد!', $data['title']);
        $this->assertStringContainsString('Omar', $data['body']);
        $this->assertStringContainsString('الألوان', $data['body']);
        $this->assertStringContainsString('خطة النطق', $data['body']);
        $this->assertStringStartsWith('أتقن', $data['body']);

        $this->assertSame(ChildResource::getUrl('progress', ['record' => $child], panel: 'admin'), $data['actions'][0]['url']);
        $this->assertSame('عرض تقدم الطفل', $data['actions'][0]['label']);
    }
}
