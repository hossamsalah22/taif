<?php

namespace App\Notifications;

use App\Models\AssessmentSubmission;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

class ReportPublishedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** Tells the app which screen the notification opens. */
    public const TYPE = 'assessment_report';

    public const MESSAGE = "Your child's screening assessment report is ready. Tap to view the official specialist analysis.";

    public function __construct(public AssessmentSubmission $submission) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            ...self::linkData($this->submission->child_id, $this->submission->id),
            'message_key' => self::MESSAGE,
            'message' => __(self::MESSAGE),
        ];
    }

    /**
     * What the app needs to open the report: which screen, which child and report, and where to fetch it.
     * report_path has no host, so the app can call it on its own API base URL.
     *
     * @return array{type: string, submission_id: int, child_id: int, report_url: string, report_path: string}
     */
    public static function linkData(int $childId, int $submissionId): array
    {
        return [
            'type' => self::TYPE,
            'submission_id' => $submissionId,
            'child_id' => $childId,
            'report_url' => self::reportUrl($childId, $submissionId),
            'report_path' => self::reportPath($childId, $submissionId),
        ];
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return (new FcmMessage(notification: new FcmNotification(
            title: __('Assessment Report'),
            body: __(self::MESSAGE),
        )))
            // FCM data values must be strings.
            ->data(array_map('strval', self::linkData($this->submission->child_id, $this->submission->id)));
    }

    /**
     * The API endpoint the app calls to show the published report.
     */
    public static function reportUrl(int $childId, int $submissionId): string
    {
        return route('api.reports.show', ['child' => $childId, 'submission' => $submissionId]);
    }

    public static function reportPath(int $childId, int $submissionId): string
    {
        return route('api.reports.show', ['child' => $childId, 'submission' => $submissionId], absolute: false);
    }
}
