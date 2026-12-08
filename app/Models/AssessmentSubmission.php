<?php

namespace App\Models;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Notifications\ReportPublishedNotification;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class AssessmentSubmission extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $fillable = [
        'child_id',
        'assessment_id',
        'assessment_version',
        'status',
        'specialist_notes',
        'strengths',
        'improvements',
        'recommendations',
        'diagnosed_severity_level',
        'report_published_at',
        'report_updated_at',
        'attempt_number',
        'performance_accuracy',
    ];

    protected $casts = [
        'report_published_at' => 'datetime',
        'report_updated_at' => 'datetime',
        'status' => AssessmentSubmissionStatusEnum::class,
        'diagnosed_severity_level' => AutismLevelEnum::class,
    ];

    /**
     * The level the specialist diagnosed, or the assessment's own level when none was chosen yet.
     * The dashboard, the parent app and the PDF report all show this value.
     */
    public function severityLevel(): ?AutismLevelEnum
    {
        return $this->diagnosed_severity_level ?? $this->loadMissing('assessment')->assessment?->autism_level;
    }

    /**
     * A published report sets the child's level: publishing it, or changing the diagnosed level of a published
     * report, updates the child's profile so the app card, the report and plan assignment all use one level.
     */
    protected static function booted(): void
    {
        static::saved(function (AssessmentSubmission $submission): void {
            if ($submission->status === AssessmentSubmissionStatusEnum::PUBLISHED
                && ($submission->wasRecentlyCreated || $submission->wasChanged(['status', 'diagnosed_severity_level', 'report_published_at']))) {
                $submission->syncChildLevel();
            }
        });
    }

    /**
     * Copies the diagnosed level to the child when this is the child's latest published report.
     * An older report being edited does not override a newer one.
     */
    public function syncChildLevel(): void
    {
        $child = $this->child;
        $level = $this->severityLevel();

        if (! $child || ! $level || $child->autism_level === $level) {
            return;
        }

        $latestPublishedId = self::query()
            ->where('child_id', $child->id)
            ->where('status', AssessmentSubmissionStatusEnum::PUBLISHED)
            ->orderByDesc('report_published_at')
            ->orderByDesc('id')
            ->value('id');

        if ($latestPublishedId === $this->id) {
            $child->update(['autism_level' => $level]);
        }
    }

    /**
     * Makes the report visible to the parent and tells them, unless they have deleted their account.
     */
    public function publish(): void
    {
        $this->update([
            'status' => AssessmentSubmissionStatusEnum::PUBLISHED,
            'report_published_at' => now(),
        ]);

        $this->child?->parent?->notify(new ReportPublishedNotification($this));
    }

    /**
     * Records that a published report was edited and tells the parent the report in the app changed.
     */
    public function notifyReportUpdated(): void
    {
        $this->update(['report_updated_at' => now()]);

        $this->child?->parent?->notify(new ReportPublishedNotification($this, isUpdate: true));
    }

    /**
     * A specialist's evaluation moves the submission to "reviewed"; a published report stays published.
     */
    public function statusAfterEvaluation(): AssessmentSubmissionStatusEnum
    {
        return $this->status === AssessmentSubmissionStatusEnum::PUBLISHED
            ? AssessmentSubmissionStatusEnum::PUBLISHED
            : AssessmentSubmissionStatusEnum::REVIEWED;
    }

    /**
     * The review status as the parent app sees it: a report the specialist has not published yet is still under review.
     */
    public function statusForParent(): string
    {
        return $this->status === AssessmentSubmissionStatusEnum::PUBLISHED ? 'published' : 'pending_review';
    }

    /**
     * App-facing label for a parent review status, including "not_started" for a child with no submission.
     */
    public static function parentStatusLabel(string $status): string
    {
        return match ($status) {
            'published' => __('Report published'),
            'pending_review' => __('Waiting for specialist review'),
            default => __('Assessment not taken yet'),
        };
    }

    public function child()
    {
        return $this->belongsTo(Child::class);
    }

    public function assessment()
    {
        return $this->belongsTo(Assessment::class);
    }

    public function answers()
    {
        return $this->hasMany(AssessmentAnswer::class);
    }
}
