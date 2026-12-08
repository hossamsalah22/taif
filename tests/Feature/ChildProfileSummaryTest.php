<?php

namespace Tests\Feature;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Filament\Resources\AssessmentSubmissions\AssessmentSubmissionResource;
use App\Filament\Resources\Children\Pages\ViewChild;
use App\Models\Admin;
use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use App\Models\LearningPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * F-05: the child page shows the assessment and plan that exist on their own pages instead of dashes.
 */
class ChildProfileSummaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->createSuperAdmin(), 'web');
    }

    public function test_child_page_shows_the_latest_assessment_and_current_plan(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $submission = $this->createSubmission($child, AssessmentSubmissionStatusEnum::PUBLISHED, AutismLevelEnum::MILD);
        $plan = LearningPlan::create([
            'name' => ['en' => 'Speech plan', 'ar' => 'Speech plan'],
            'autism_level' => AutismLevelEnum::MILD,
            'weekly_sessions_count' => 4,
            'phase_duration' => '3 months',
        ]);
        ChildLearningPlan::create(['child_id' => $child->id, 'learning_plan_id' => $plan->id, 'status' => ChildLearningPlanStatusEnum::InProgress]);

        Livewire::test(ViewChild::class, ['record' => $child->id])
            ->assertOk()
            ->assertSee('80%')
            ->assertSee(AssessmentSubmissionResource::getUrl('view', ['record' => $submission]), escape: false)
            ->assertSee(AssessmentSubmissionStatusEnum::PUBLISHED->getLabel())
            ->assertSee($plan->selectionLabel())
            ->assertSee(ChildLearningPlanStatusEnum::label(ChildLearningPlanStatusEnum::InProgress))
            ->assertSee('3 months')
            ->assertDontSee(__('Differs from the profile level. The parent app shows this level in the report.'));
    }

    public function test_publishing_a_report_updates_the_child_level(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $submission = $this->createSubmission($child, AssessmentSubmissionStatusEnum::REVIEWED, AutismLevelEnum::MODERATE);

        $this->assertSame(AutismLevelEnum::MILD, $child->fresh()->autism_level);

        $submission->publish();

        $this->assertSame(AutismLevelEnum::MODERATE, $child->fresh()->autism_level);
    }

    public function test_changing_the_level_of_a_published_report_updates_the_child(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $submission = $this->createSubmission($child, AssessmentSubmissionStatusEnum::PUBLISHED, AutismLevelEnum::MILD);

        $submission->update(['diagnosed_severity_level' => AutismLevelEnum::SEVERE]);

        $this->assertSame(AutismLevelEnum::SEVERE, $child->fresh()->autism_level);
    }

    public function test_editing_an_older_report_does_not_override_the_latest_one(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $older = $this->createSubmission($child, AssessmentSubmissionStatusEnum::PUBLISHED, AutismLevelEnum::MILD);
        $older->update(['report_published_at' => now()->subMonth()]);
        $this->createSubmission($child, AssessmentSubmissionStatusEnum::PUBLISHED, AutismLevelEnum::MODERATE);

        $older->update(['diagnosed_severity_level' => AutismLevelEnum::SEVERE]);

        $this->assertSame(AutismLevelEnum::MODERATE, $child->fresh()->autism_level);
    }

    public function test_unpublished_report_does_not_change_the_child_level(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $this->createSubmission($child, AssessmentSubmissionStatusEnum::REVIEWED, AutismLevelEnum::SEVERE);

        $this->assertSame(AutismLevelEnum::MILD, $child->fresh()->autism_level);
    }

    public function test_child_page_flags_a_diagnosed_level_that_differs_from_the_profile(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $this->createSubmission($child, AssessmentSubmissionStatusEnum::PUBLISHED, AutismLevelEnum::MODERATE);
        // Reports published before the level was synced can still differ.
        Child::query()->whereKey($child->id)->update(['autism_level' => AutismLevelEnum::MILD->value]);

        Livewire::test(ViewChild::class, ['record' => $child->id])
            ->assertOk()
            ->assertSee(AutismLevelEnum::label(AutismLevelEnum::MODERATE))
            ->assertSee(__('Differs from the profile level. The parent app shows this level in the report.'));
    }

    public function test_unpublished_report_does_not_set_the_diagnosed_level(): void
    {
        $child = Child::factory()->create(['autism_level' => AutismLevelEnum::MILD]);
        $this->createSubmission($child, AssessmentSubmissionStatusEnum::REVIEWED, AutismLevelEnum::MODERATE);

        Livewire::test(ViewChild::class, ['record' => $child->id])
            ->assertOk()
            ->assertSee(__('No published report yet'))
            ->assertSee(AssessmentSubmissionStatusEnum::REVIEWED->getLabel());
    }

    public function test_child_without_assessment_or_plan_says_so(): void
    {
        $child = Child::factory()->create();

        Livewire::test(ViewChild::class, ['record' => $child->id])
            ->assertOk()
            ->assertSee(__('Not assessed yet'))
            ->assertSee(__('No plan assigned'));
    }

    public function test_completed_plan_is_still_shown(): void
    {
        $child = Child::factory()->create();
        $plan = LearningPlan::create([
            'name' => ['en' => 'Finished plan', 'ar' => 'Finished plan'],
            'autism_level' => AutismLevelEnum::MILD,
            'weekly_sessions_count' => 3,
            'phase_duration' => '1 month',
        ]);
        ChildLearningPlan::create(['child_id' => $child->id, 'learning_plan_id' => $plan->id, 'status' => ChildLearningPlanStatusEnum::Completed]);

        Livewire::test(ViewChild::class, ['record' => $child->id])
            ->assertOk()
            ->assertSee($plan->selectionLabel())
            ->assertSee(ChildLearningPlanStatusEnum::label(ChildLearningPlanStatusEnum::Completed));
    }

    private function createSubmission(Child $child, AssessmentSubmissionStatusEnum $status, AutismLevelEnum $diagnosed): AssessmentSubmission
    {
        $assessment = Assessment::firstOrCreate(
            ['autism_level' => AutismLevelEnum::MILD->value],
            ['title' => ['en' => 'Screening', 'ar' => 'فحص']],
        );

        return AssessmentSubmission::create([
            'child_id' => $child->id,
            'assessment_id' => $assessment->id,
            'status' => $status,
            'performance_accuracy' => 80,
            'diagnosed_severity_level' => $diagnosed,
            'report_published_at' => $status === AssessmentSubmissionStatusEnum::PUBLISHED ? now() : null,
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
