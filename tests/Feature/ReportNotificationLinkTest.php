<?php

namespace Tests\Feature;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Models\Assessment;
use App\Models\AssessmentSubmission;
use App\Models\Child;
use App\Notifications\ReportPublishedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportNotificationLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_notification_links_to_the_published_report(): void
    {
        $submission = $this->createSubmission();
        $parent = $submission->child->parent;

        $submission->publish();

        $reportUrl = route('api.reports.show', ['child' => $submission->child_id, 'submission' => $submission->id]);

        $notification = $this->actingAs($parent, 'user')
            ->getJson('/api/user/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.type', 'ReportPublishedNotification')
            ->assertJsonPath('data.notifications.0.data.submission_id', $submission->id)
            ->assertJsonPath('data.notifications.0.data.child_id', $submission->child_id)
            ->assertJsonPath('data.notifications.0.data.report_url', $reportUrl);

        $this->getJson($reportUrl)
            ->assertOk()
            ->assertJsonPath('report.submission_id', $submission->id);
    }

    public function test_older_report_notifications_get_the_report_link(): void
    {
        $submission = $this->createSubmission();
        $submission->update(['status' => AssessmentSubmissionStatusEnum::PUBLISHED]);
        $parent = $submission->child->parent;

        $parent->notifications()->create([
            'id' => fake()->uuid(),
            'type' => ReportPublishedNotification::class,
            'data' => ['submission_id' => $submission->id, 'message' => ReportPublishedNotification::MESSAGE],
        ]);

        $this->actingAs($parent, 'user')
            ->getJson('/api/user/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.data.child_id', $submission->child_id)
            ->assertJsonPath(
                'data.notifications.0.data.report_url',
                route('api.reports.show', ['child' => $submission->child_id, 'submission' => $submission->id]),
            );
    }

    public function test_report_notification_for_a_deleted_submission_has_no_link(): void
    {
        $submission = $this->createSubmission();
        $parent = $submission->child->parent;

        $parent->notifications()->create([
            'id' => fake()->uuid(),
            'type' => ReportPublishedNotification::class,
            'data' => ['submission_id' => $submission->id + 1000, 'message' => ReportPublishedNotification::MESSAGE],
        ]);

        $this->actingAs($parent, 'user')
            ->getJson('/api/user/notifications')
            ->assertOk()
            ->assertJsonMissingPath('data.notifications.0.data.report_url');
    }

    public function test_report_opens_with_the_standard_response_envelope(): void
    {
        $submission = $this->createSubmission();
        $submission->publish();

        $this->actingAs($submission->child->parent, 'user')
            ->getJson(ReportPublishedNotification::reportPath($submission->child_id, $submission->id))
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.submission_id', $submission->id)
            ->assertJsonPath('data.child_id', $submission->child_id)
            ->assertJsonPath('report.submission_id', $submission->id);
    }

    public function test_report_errors_use_the_standard_error_response(): void
    {
        $submission = $this->createSubmission();
        $path = ReportPublishedNotification::reportPath($submission->child_id, $submission->id);

        $this->actingAs($submission->child->parent, 'user')
            ->getJson($path)
            ->assertStatus(400)
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', __('The report is not published yet.'));

        $submission->publish();
        $otherParent = Child::factory()->create()->parent;

        $this->actingAs($otherParent, 'user')
            ->getJson($path)
            ->assertNotFound()
            ->assertJsonPath('status', false);
    }

    public function test_notification_carries_the_screen_type_and_a_relative_report_path(): void
    {
        $submission = $this->createSubmission();
        $submission->publish();

        $this->actingAs($submission->child->parent, 'user')
            ->getJson('/api/user/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.data.type', ReportPublishedNotification::TYPE)
            ->assertJsonPath('data.notifications.0.data.report_path', "/api/user/children/{$submission->child_id}/assessments/{$submission->id}/report");
    }

    public function test_stored_link_with_a_wrong_server_address_is_rebuilt(): void
    {
        $submission = $this->createSubmission();
        $submission->update(['status' => AssessmentSubmissionStatusEnum::PUBLISHED]);
        $parent = $submission->child->parent;

        $parent->notifications()->create([
            'id' => fake()->uuid(),
            'type' => ReportPublishedNotification::class,
            'data' => [
                'submission_id' => $submission->id,
                'child_id' => $submission->child_id,
                'report_url' => "http://localhost/api/user/children/{$submission->child_id}/assessments/{$submission->id}/report",
                'message' => ReportPublishedNotification::MESSAGE,
            ],
        ]);

        $this->actingAs($parent, 'user')
            ->getJson('/api/user/notifications')
            ->assertOk()
            ->assertJsonPath('data.notifications.0.data.report_url', ReportPublishedNotification::reportUrl($submission->child_id, $submission->id));
    }

    public function test_push_message_data_is_all_strings_and_names_the_screen(): void
    {
        $submission = $this->createSubmission();

        $data = (new ReportPublishedNotification($submission))->toFcm($submission->child->parent)->data;

        $this->assertSame(ReportPublishedNotification::TYPE, $data['type']);
        $this->assertSame((string) $submission->id, $data['submission_id']);
        $this->assertSame((string) $submission->child_id, $data['child_id']);
        $this->assertContainsOnly('string', $data);
    }

    private function createSubmission(): AssessmentSubmission
    {
        $assessment = Assessment::firstOrCreate(
            ['autism_level' => AutismLevelEnum::MILD->value],
            ['title' => ['en' => 'Screening', 'ar' => 'فحص']],
        );

        return AssessmentSubmission::create([
            'child_id' => Child::factory()->create()->id,
            'assessment_id' => $assessment->id,
            'status' => 'reviewed_with_report',
            'performance_accuracy' => 80,
        ]);
    }
}
