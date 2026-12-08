<?php

namespace Tests\Feature;

use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Enums\DifficultyLevel;
use App\Enums\ExerciseTypeEnum;
use App\Enums\SubscriptionStatusEnum;
use App\Filament\Resources\Admins\Pages\CreateAdmin;
use App\Filament\Resources\Admins\Pages\ListAdmins;
use App\Filament\Resources\ChildLearningPlans\Pages\CreateChildLearningPlan;
use App\Filament\Resources\ChildLearningPlans\Pages\EditChildLearningPlan;
use App\Filament\Resources\Children\Pages\ViewChild;
use App\Filament\Resources\LearningPlans\Pages\ListLearningPlans;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserInfolist;
use App\Models\Admin;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use App\Models\Country;
use App\Models\LearningExercise;
use App\Models\LearningGoal;
use App\Models\LearningLesson;
use App\Models\LearningPlan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\AdminWelcomeNotification;
use App\Services\AnalyticsService;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminReportFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->createSuperAdmin(), 'web');
    }

    // F16: parents who never confirmed their phone are not shown.

    public function test_parents_list_hides_accounts_that_did_not_verify_their_phone(): void
    {
        $verified = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $google = User::factory()->unverified()->create(['google_id' => 'google-1']);

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$verified, $google])
            ->assertCanNotSeeTableRecords([$unverified]);
    }

    public function test_dashboard_counts_only_verified_parents(): void
    {
        User::factory()->count(2)->create();
        User::factory()->unverified()->create();

        $kpis = AnalyticsService::getDashboardKpis(now()->subDay(), now());

        $this->assertSame(2, $kpis['total_registered_parents']);
    }

    // A parent with children cannot be deleted.

    public function test_parent_with_children_cannot_be_deleted(): void
    {
        $parent = User::factory()->create();
        Child::factory()->create(['parent_id' => $parent->id]);

        Livewire::test(ListUsers::class)
            ->assertActionDisabled(TestAction::make(DeleteAction::class)->table($parent));

        $this->assertNotSoftDeleted($parent);
    }

    public function test_parent_without_children_can_still_be_deleted(): void
    {
        $parent = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make(DeleteAction::class)->table($parent));

        $this->assertSoftDeleted($parent);
    }

    public function test_bulk_delete_skips_parents_with_children(): void
    {
        $withChildren = User::factory()->create();
        Child::factory()->create(['parent_id' => $withChildren->id]);
        $withoutChildren = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->selectTableRecords([$withChildren->id, $withoutChildren->id])
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertNotSoftDeleted($withChildren);
        $this->assertSoftDeleted($withoutChildren);
    }

    public function test_parent_with_children_cannot_be_ticked_for_bulk_actions(): void
    {
        $withChildren = User::factory()->create();
        Child::factory()->create(['parent_id' => $withChildren->id]);
        $withoutChildren = User::factory()->create();
        $deletedWithChildren = User::factory()->create();
        Child::factory()->create(['parent_id' => $deletedWithChildren->id]);
        $deletedWithChildren->delete();

        $table = Livewire::test(ListUsers::class)->instance()->getTable();

        $this->assertFalse($table->isRecordSelectable($withChildren->loadCount('children')));
        $this->assertTrue($table->isRecordSelectable($withoutChildren->loadCount('children')));
        $this->assertTrue($table->isRecordSelectable($deletedWithChildren->loadCount('children')));
    }

    public function test_select_all_then_bulk_delete_leaves_parents_with_children(): void
    {
        $withChildren = User::factory()->create();
        Child::factory()->create(['parent_id' => $withChildren->id]);
        $withoutChildren = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->set('isTrackingDeselectedTableRecords', true)
            ->callAction(TestAction::make('delete')->table()->bulk());

        $this->assertNotSoftDeleted($withChildren);
        $this->assertSoftDeleted($withoutChildren);
    }

    // The unfinished "assign global plan" and "archive plan" buttons are gone.

    public function test_child_page_no_longer_shows_global_plan_and_archive_buttons(): void
    {
        $child = Child::factory()->create();

        Livewire::test(ViewChild::class, ['record' => $child->id])
            ->assertOk()
            ->assertDontSee(__('Assign Global Plan'))
            ->assertDontSee(__('Archive Plan'));
    }

    // F22: free access granted today for one day shows one remaining day.

    public function test_free_access_granted_today_counts_the_day_as_remaining(): void
    {
        $parent = User::factory()->create();

        $subscription = Subscription::create([
            'parent_id' => $parent->id,
            'status' => SubscriptionStatusEnum::ACTIVE,
            'start_date' => now(),
            'expiry_date' => now()->addDay(),
            'is_free' => true,
            'amount_paid' => 0,
        ]);

        $this->assertSame(1, UserInfolist::remainingDays($subscription));

        $this->travel(2)->days();

        $this->assertSame(0, UserInfolist::remainingDays($subscription));
    }

    // F32: copying a plan keeps its goals.

    public function test_copying_a_plan_keeps_its_goals_in_order(): void
    {
        $plan = $this->createPlan('Content trial', AutismLevelEnum::MILD);
        $first = $this->createGoal('First');
        $second = $this->createGoal('Second');
        $plan->goals()->attach([$first->id => ['display_priority' => 1], $second->id => ['display_priority' => 2]]);

        Livewire::test(ListLearningPlans::class)
            ->callAction(TestAction::make('replicate')->table($plan))
            ->assertHasNoActionErrors();

        $copy = LearningPlan::query()->whereKeyNot($plan->id)->sole();

        $this->assertSame('Content trial ('.__('Copy', locale: 'en').')', $copy->getTranslation('name', 'en'));
        $this->assertSame([$first->id, $second->id], $copy->goals()->pluck('learning_goals.id')->all());
        $this->assertSame(0, $copy->childLearningPlans()->count());
        $this->assertSame(2, $plan->goals()->count());
    }

    // F35: a plan with missing lessons or exercises cannot be assigned.

    public function test_plan_content_problems_list_goals_without_lessons_and_lessons_without_exercises(): void
    {
        $plan = $this->createPlan('Incomplete', AutismLevelEnum::MILD);
        $this->assertSame([__('The plan has no goals.')], $plan->contentProblems());

        $empty = $this->createGoal('Empty goal');
        $withLesson = $this->createGoal('Goal with lesson');
        $this->createLesson($withLesson, 'No exercises');
        $plan->goals()->attach([$empty->id, $withLesson->id]);

        $plan = $plan->fresh();

        $this->assertFalse($plan->isReadyToAssign());
        $this->assertCount(2, $plan->contentProblems());
        $this->assertTrue($this->createReadyPlan(AutismLevelEnum::MILD)->isReadyToAssign());
    }

    public function test_incomplete_plan_cannot_be_assigned_from_the_plans_list(): void
    {
        $plan = $this->createPlan('Incomplete', AutismLevelEnum::MILD);
        $plan->goals()->attach($this->createGoal('Empty goal'));

        Livewire::test(ListLearningPlans::class)
            ->assertActionDisabled(TestAction::make('assign_to_children')->table($plan));
    }

    public function test_incomplete_plan_cannot_be_assigned_from_the_assignment_form(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $plan = $this->createPlan('Incomplete', AutismLevelEnum::MILD);

        Livewire::test(CreateChildLearningPlan::class)
            ->fillForm([
                'child_id' => $child->id,
                'learning_plan_id' => $plan->id,
                'status' => ChildLearningPlanStatusEnum::InProgress->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['learning_plan_id']);

        $this->assertSame(0, ChildLearningPlan::count());
    }

    // F34: severity level must match, and "completed" needs 100% progress.

    public function test_plan_of_another_severity_level_cannot_be_assigned(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MODERATE]);
        $plan = $this->createReadyPlan(AutismLevelEnum::MILD);

        Livewire::test(CreateChildLearningPlan::class)
            ->fillForm([
                'child_id' => $child->id,
                'learning_plan_id' => $plan->id,
                'status' => ChildLearningPlanStatusEnum::InProgress->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['learning_plan_id']);
    }

    public function test_assignment_cannot_be_marked_completed_with_progress_below_100(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $plan = $this->createReadyPlan(AutismLevelEnum::MILD);
        $assignment = ChildLearningPlan::create([
            'child_id' => $child->id,
            'learning_plan_id' => $plan->id,
            'status' => ChildLearningPlanStatusEnum::InProgress,
        ]);

        Livewire::test(EditChildLearningPlan::class, ['record' => $assignment->id])
            ->fillForm(['status' => ChildLearningPlanStatusEnum::Completed->value])
            ->call('save')
            ->assertHasFormErrors(['status']);

        $this->assertSame(ChildLearningPlanStatusEnum::InProgress, $assignment->fresh()->status);
    }

    public function test_assignment_can_be_marked_completed_when_every_exercise_is_done(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $plan = $this->createReadyPlan(AutismLevelEnum::MILD);
        $child->completedExercises()->attach(LearningExercise::query()->pluck('id'));
        $assignment = ChildLearningPlan::create([
            'child_id' => $child->id,
            'learning_plan_id' => $plan->id,
            'status' => ChildLearningPlanStatusEnum::InProgress,
        ]);

        Livewire::test(EditChildLearningPlan::class, ['record' => $assignment->id])
            ->fillForm(['status' => ChildLearningPlanStatusEnum::Completed->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(ChildLearningPlanStatusEnum::Completed, $assignment->fresh()->status);
    }

    // F39: creating an admin explains and sends the login details; they can be resent.

    public function test_creating_an_admin_emails_the_login_details(): void
    {
        Notification::fake();
        $role = Role::findOrCreate('Specialist', 'web');
        Country::create(['iso' => 'SA', 'name' => ['en' => 'Saudi Arabia', 'ar' => 'السعودية'], 'phonecode' => 966]);

        Livewire::test(CreateAdmin::class)
            ->assertSee(__('The login details are sent to this address.'))
            ->fillForm([
                'name' => 'Specialist One',
                'email' => 'specialist@example.com',
                'country_code' => 'SA',
                'phone' => '512345678',
                'roles' => [$role->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Notification::assertSentTo(Admin::where('email', 'specialist@example.com')->sole(), AdminWelcomeNotification::class);
    }

    public function test_admin_phone_is_marked_as_required(): void
    {
        Livewire::test(CreateAdmin::class)
            ->fillForm(['phone' => null])
            ->call('create')
            ->assertHasFormErrors(['phone' => 'required']);
    }

    public function test_login_details_can_be_resent_with_a_new_password(): void
    {
        Notification::fake();
        $admin = Admin::create([
            'name' => 'Specialist',
            'email' => 'specialist@example.com',
            'phone' => '500000002',
            'password' => 'old-password',
            'is_active' => true,
        ]);

        Livewire::test(ListAdmins::class)
            ->callAction(TestAction::make('resend_login_details')->table($admin));

        $this->assertFalse(Hash::check('old-password', $admin->fresh()->password));
        Notification::assertSentTo($admin, AdminWelcomeNotification::class);
    }

    private function createReadyPlan(AutismLevelEnum $level): LearningPlan
    {
        $plan = $this->createPlan('Ready plan', $level);
        $goal = $this->createGoal('Goal');
        $lesson = $this->createLesson($goal, 'Lesson');

        LearningExercise::create([
            'learning_lesson_id' => $lesson->id,
            'type' => ExerciseTypeEnum::INSTRUCTIONAL_VIDEO,
            'prompt' => ['en' => 'Watch', 'ar' => 'Watch'],
            'difficulty_level' => DifficultyLevel::LOW,
            'is_locked' => true,
            'max_attempts' => 3,
            'display_priority' => 1,
            'configuration' => ['video_url' => 'https://example.com/video.mp4'],
        ]);

        $plan->goals()->attach($goal);

        return $plan;
    }

    private function createPlan(string $name, AutismLevelEnum $level): LearningPlan
    {
        return LearningPlan::create([
            'name' => ['en' => $name, 'ar' => $name],
            'autism_level' => $level,
            'weekly_sessions_count' => 3,
            'phase_duration' => '3 months',
        ]);
    }

    private function createGoal(string $name): LearningGoal
    {
        return LearningGoal::create([
            'name' => ['en' => $name, 'ar' => $name],
            'is_locked' => true,
            'display_priority' => 1,
        ]);
    }

    private function createLesson(LearningGoal $goal, string $name): LearningLesson
    {
        return LearningLesson::create([
            'learning_goal_id' => $goal->id,
            'name' => ['en' => $name, 'ar' => $name],
            'is_locked' => true,
            'display_priority' => 1,
        ]);
    }

    private function createSuperAdmin(): Admin
    {
        $admin = Admin::create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'phone' => '500000001',
            'password' => 'password',
            'is_active' => true,
        ]);

        $admin->assignRole(Role::findOrCreate('Super Admin', 'web'));

        return $admin;
    }
}
