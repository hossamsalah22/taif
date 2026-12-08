<?php

namespace Tests\Feature;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Enums\DifficultyLevel;
use App\Enums\ExerciseTypeEnum;
use App\Filament\Resources\AssessmentSubmissions\AssessmentSubmissionResource;
use App\Filament\Resources\ChildLearningPlans\Pages\CreateChildLearningPlan;
use App\Filament\Resources\ChildLearningPlans\Pages\ViewChildLearningPlan;
use App\Filament\Resources\Children\Pages\ViewChild;
use App\Filament\Resources\LearningPlans\Pages\ListLearningPlans;
use App\Models\Admin;
use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use App\Models\LearningExercise;
use App\Models\LearningGoal;
use App\Models\LearningLesson;
use App\Models\LearningPlan;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * F-33: a child's plan shows and records the assessment result it is based on and why its goals were chosen.
 */
class ChildPlanAssessmentBasisTest extends TestCase
{
    use RefreshDatabase;

    private Child $child;

    private LearningPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->createSuperAdmin(), 'web');
        $this->child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $this->plan = $this->createReadyPlan();
    }

    public function test_choosing_a_child_shows_their_latest_published_report_and_saves_the_link_and_reason(): void
    {
        $this->createReport($this->child, AssessmentSubmissionStatusEnum::PUBLISHED, 'Older strengths');
        $this->travel(1)->minute();
        $latest = $this->createReport($this->child, AssessmentSubmissionStatusEnum::PUBLISHED, 'Names colours correctly');

        Livewire::test(CreateChildLearningPlan::class)
            ->fillForm(['child_id' => $this->child->id])
            ->assertSchemaStateSet(['assessment_submission_id' => $latest->id])
            ->assertSee('Names colours correctly')
            ->assertSee('Needs help with eye contact')
            ->fillForm([
                'learning_plan_id' => $this->plan->id,
                'status' => ChildLearningPlanStatusEnum::InProgress->value,
                'plan_rationale' => 'The greetings goal works on eye contact.',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $assignment = ChildLearningPlan::query()->sole();
        $this->assertSame($latest->id, $assignment->assessment_submission_id);
        $this->assertSame('The greetings goal works on eye contact.', $assignment->plan_rationale);
    }

    public function test_a_report_of_another_child_cannot_be_linked(): void
    {
        $otherReport = $this->createReport(Child::factory()->create(), AssessmentSubmissionStatusEnum::PUBLISHED, 'Other child');

        Livewire::test(CreateChildLearningPlan::class)
            ->fillForm([
                'child_id' => $this->child->id,
                'assessment_submission_id' => $otherReport->id,
                'learning_plan_id' => $this->plan->id,
                'status' => ChildLearningPlanStatusEnum::InProgress->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['assessment_submission_id']);
    }

    public function test_plan_and_child_pages_show_the_report_and_the_reason(): void
    {
        $report = $this->createReport($this->child, AssessmentSubmissionStatusEnum::PUBLISHED, 'Names colours correctly');
        $assignment = ChildLearningPlan::create([
            'child_id' => $this->child->id,
            'learning_plan_id' => $this->plan->id,
            'assessment_submission_id' => $report->id,
            'plan_rationale' => 'The greetings goal works on eye contact.',
            'status' => ChildLearningPlanStatusEnum::InProgress,
        ]);
        $reportUrl = AssessmentSubmissionResource::getUrl('view', ['record' => $report]);

        Livewire::test(ViewChildLearningPlan::class, ['record' => $assignment->id])
            ->assertSee(__('Report #:id', ['id' => $report->id]))
            ->assertSee('Names colours correctly')
            ->assertSee('Needs help with eye contact')
            ->assertSee('The greetings goal works on eye contact.')
            ->assertSee($reportUrl, escape: false);

        Livewire::test(ViewChild::class, ['record' => $this->child->id])
            ->assertSee('The greetings goal works on eye contact.')
            ->assertSee($reportUrl, escape: false);
    }

    public function test_plan_without_a_report_still_opens(): void
    {
        $assignment = ChildLearningPlan::create([
            'child_id' => $this->child->id,
            'learning_plan_id' => $this->plan->id,
            'status' => ChildLearningPlanStatusEnum::InProgress,
        ]);

        Livewire::test(ViewChildLearningPlan::class, ['record' => $assignment->id])
            ->assertOk()
            ->assertSee(__('No assessment report linked'))
            ->assertSee(__('No reason written yet'));
    }

    public function test_assigning_from_the_plans_list_links_each_child_latest_published_report(): void
    {
        $report = $this->createReport($this->child, AssessmentSubmissionStatusEnum::PUBLISHED, 'Names colours correctly');

        Livewire::test(ListLearningPlans::class)
            ->callAction(TestAction::make('assign_to_children')->table($this->plan), ['child_ids' => [$this->child->id]])
            ->assertHasNoErrors();

        $this->assertSame($report->id, ChildLearningPlan::query()->sole()->assessment_submission_id);
    }

    private function createReport(Child $child, AssessmentSubmissionStatusEnum $status, string $strengths): AssessmentSubmission
    {
        $assessment = Assessment::firstOrCreate(
            ['autism_level' => AutismLevelEnum::MILD->value],
            ['title' => ['en' => 'Screening', 'ar' => 'فحص']],
        );

        return AssessmentSubmission::create([
            'child_id' => $child->id,
            'assessment_id' => $assessment->id,
            'status' => $status,
            'performance_accuracy' => 60,
            'diagnosed_severity_level' => AutismLevelEnum::MILD,
            'strengths' => $strengths,
            'improvements' => 'Needs help with eye contact',
            'recommendations' => 'Practise greetings daily',
            'report_published_at' => $status === AssessmentSubmissionStatusEnum::PUBLISHED ? now() : null,
        ]);
    }

    private function createReadyPlan(): LearningPlan
    {
        $plan = LearningPlan::create([
            'name' => ['en' => 'Communication basics', 'ar' => 'أساسيات التواصل'],
            'autism_level' => AutismLevelEnum::MILD,
            'weekly_sessions_count' => 3,
            'phase_duration' => '3 months',
        ]);
        $goal = LearningGoal::create(['name' => ['en' => 'Greetings', 'ar' => 'التحية'], 'is_locked' => true, 'display_priority' => 1]);
        $lesson = LearningLesson::create(['learning_goal_id' => $goal->id, 'name' => ['en' => 'Hello', 'ar' => 'مرحبا'], 'is_locked' => true, 'display_priority' => 1]);
        LearningExercise::create([
            'learning_lesson_id' => $lesson->id,
            'type' => ExerciseTypeEnum::INSTRUCTIONAL_VIDEO,
            'prompt' => ['en' => 'Watch', 'ar' => 'Watch'],
            'difficulty_level' => DifficultyLevel::LOW,
            'is_locked' => true,
            'max_attempts' => 3,
            'display_priority' => 1,
            'configuration' => ['video_url' => 'https://example.com/hello.mp4'],
        ]);
        $plan->goals()->attach($goal);

        return $plan;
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
