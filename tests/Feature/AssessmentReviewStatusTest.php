<?php

namespace Tests\Feature;

use App\Enums\AssessmentStatusEnum;
use App\Enums\AssessmentSubmissionStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\Child;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * F-19: the app must know an assessment is still waiting for the specialist before showing the child's level.
 */
class AssessmentReviewStatusTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private Child $child;

    private Assessment $assessment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parent = User::factory()->create();
        $this->child = Child::factory()->create(['parent_id' => $this->parent->id, 'autism_level' => AutismLevelEnum::MILD]);
        $this->assessment = Assessment::create([
            'autism_level' => AutismLevelEnum::MILD->value,
            'title' => ['en' => 'Screening', 'ar' => 'فحص'],
            'status' => AssessmentStatusEnum::ACTIVE->value,
        ]);
    }

    public function test_child_without_an_assessment_is_not_started(): void
    {
        $this->actingAsParent()->getJson("/api/user/children/{$this->child->id}")
            ->assertOk()
            ->assertJsonPath('data.assessment_status', 'not_started')
            ->assertJsonPath('data.is_level_confirmed', false);
    }

    public function test_submitting_returns_waiting_for_review_and_keeps_the_level(): void
    {
        $question = Question::create([
            'assessment_id' => $this->assessment->id,
            'prompt' => ['en' => 'Pick', 'ar' => 'اختر'],
            'exercise_type' => 'image_selection',
            'order' => 1,
        ]);
        $option = QuestionOption::create(['question_id' => $question->id, 'order' => 1, 'is_correct' => true]);

        $response = $this->actingAsParent()->postJson("/api/user/children/{$this->child->id}/assessments/submit", [
            'assessment_id' => $this->assessment->id,
            'answers' => [['question_id' => $question->id, 'answer_data' => [$option->id]]],
        ]);

        $submission = AssessmentSubmission::query()->sole();
        $response->assertOk()
            ->assertJsonPath('data.submission_id', $submission->id)
            ->assertJsonPath('data.assessment_status', 'pending_review')
            ->assertJsonPath('data.assessment_status_label', __('Waiting for specialist review'))
            ->assertJsonPath('data.is_level_confirmed', false);

        $this->actingAsParent()->getJson("/api/user/children/{$this->child->id}")
            ->assertJsonPath('data.assessment_status', 'pending_review')
            ->assertJsonPath('data.is_level_confirmed', false)
            ->assertJsonPath('data.autism_level', AutismLevelEnum::MILD->value);
    }

    public function test_a_reviewed_report_stays_pending_until_it_is_published(): void
    {
        $submission = $this->createSubmission(AssessmentSubmissionStatusEnum::REVIEWED, AutismLevelEnum::MODERATE);

        $this->actingAsParent()->getJson("/api/user/children/{$this->child->id}")
            ->assertJsonPath('data.assessment_status', 'pending_review')
            ->assertJsonPath('data.is_level_confirmed', false)
            ->assertJsonPath('data.autism_level', AutismLevelEnum::MILD->value);

        $submission->publish();

        $this->actingAsParent()->getJson("/api/user/children/{$this->child->id}")
            ->assertJsonPath('data.assessment_status', 'published')
            ->assertJsonPath('data.assessment_status_label', __('Report published'))
            ->assertJsonPath('data.is_level_confirmed', true)
            ->assertJsonPath('data.autism_level', AutismLevelEnum::MODERATE->value);
    }

    public function test_a_retake_is_pending_while_the_earlier_level_stays_confirmed(): void
    {
        $this->createSubmission(AssessmentSubmissionStatusEnum::PUBLISHED, AutismLevelEnum::MILD);
        $this->travel(1)->minute();
        $this->createSubmission(AssessmentSubmissionStatusEnum::PENDING_REVIEW, null);

        $this->actingAsParent()->getJson("/api/user/children/{$this->child->id}")
            ->assertJsonPath('data.assessment_status', 'pending_review')
            ->assertJsonPath('data.is_level_confirmed', true);
    }

    private function createSubmission(AssessmentSubmissionStatusEnum $status, ?AutismLevelEnum $diagnosed): AssessmentSubmission
    {
        return AssessmentSubmission::create([
            'child_id' => $this->child->id,
            'assessment_id' => $this->assessment->id,
            'status' => $status,
            'performance_accuracy' => 80,
            'diagnosed_severity_level' => $diagnosed,
            'report_published_at' => $status === AssessmentSubmissionStatusEnum::PUBLISHED ? now() : null,
        ]);
    }

    private function actingAsParent(): static
    {
        return $this->actingAs($this->parent, 'sanctum')->actingAs($this->parent, 'user');
    }
}
