<?php

namespace App\Models;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Enums\GenderEnum;
use App\Enums\SpeechStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Guarded(['id'])]
class Child extends Model
{
    use HasFactory;

    protected $casts = [
        'gender' => GenderEnum::class,
        'autism_level' => AutismLevelEnum::class,
        'speech_status' => SpeechStatusEnum::class,
        'force_re_test' => 'boolean',
    ];

    protected $with = ['assessmentSubmissions'];

    /**
     * Get the parent that owns the child.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id');
    }

    public function assessmentSubmissions(): HasMany
    {
        return $this->hasMany(AssessmentSubmission::class);
    }

    public function childLearningPlans(): HasMany
    {
        return $this->hasMany(ChildLearningPlan::class);
    }

    /**
     * The child's most recent assessment submission, whatever its review status.
     */
    public function latestAssessmentSubmission(): ?AssessmentSubmission
    {
        return $this->assessmentSubmissions->sortByDesc(fn (AssessmentSubmission $submission): array => [$submission->created_at, $submission->id])->first();
    }

    /**
     * The most recent report published to the parent: its level is the one the parent sees in the app.
     */
    public function latestPublishedSubmission(): ?AssessmentSubmission
    {
        return $this->assessmentSubmissions
            ->where('status', AssessmentSubmissionStatusEnum::PUBLISHED)
            ->sortByDesc(fn (AssessmentSubmission $submission): array => [$submission->report_published_at, $submission->id])
            ->first();
    }

    /**
     * Review status of the child's latest assessment, as the parent app shows it.
     */
    public function assessmentStatusForParent(): string
    {
        return $this->latestAssessmentSubmission()?->statusForParent() ?? 'not_started';
    }

    /**
     * The level is confirmed once a specialist has published at least one report for the child.
     */
    public function hasConfirmedLevel(): bool
    {
        return $this->latestPublishedSubmission() !== null;
    }

    /**
     * The plan the child is working on, as the parent app shows it.
     */
    public function currentLearningPlan(): ?ChildLearningPlan
    {
        return once(fn (): ?ChildLearningPlan => ChildLearningPlan::currentFor($this));
    }

    public function completedGoals()
    {
        return $this->belongsToMany(LearningGoal::class, 'child_completed_goals')->withTimestamps();
    }

    public function completedLessons()
    {
        return $this->belongsToMany(LearningLesson::class, 'child_completed_lessons')->withTimestamps();
    }

    public function completedExercises()
    {
        return $this->belongsToMany(LearningExercise::class, 'child_completed_exercises')->withTimestamps();
    }

    public function rewards()
    {
        return $this->hasMany(ChildReward::class);
    }
}
