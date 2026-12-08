<?php

namespace App\Filament\Resources\ChildLearningPlans\Schemas;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Enums\AutismLevelEnum;
use App\Filament\Resources\AssessmentSubmissions\AssessmentSubmissionResource;
use App\Models\AssessmentSubmission;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use Closure;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The assessment result a child's plan is based on, shown read-only in the plan form and on the plan page,
 * so the specialist sees the strengths and areas to improve the plan's goals should answer.
 */
class AssessmentBasisSummary
{
    /**
     * @param  bool  $fromFormState  Read the chosen report from the form (plan form) instead of the saved plan (plan page).
     * @return array<int, TextEntry>
     */
    public static function entries(bool $fromFormState = false): array
    {
        $report = fn (Get $get, mixed $record): ?AssessmentSubmission => self::find(
            $fromFormState ? $get('assessment_submission_id') : ($record instanceof ChildLearningPlan ? $record->assessment_submission_id : null),
        );

        return [
            TextEntry::make('basis_report')
                ->label(__('Assessment report'))
                ->state(self::using($report, fn (AssessmentSubmission $submission): string => self::label($submission)))
                ->url(self::using($report, fn (AssessmentSubmission $submission): ?string => AssessmentSubmissionResource::canView($submission)
                    ? AssessmentSubmissionResource::getUrl('view', ['record' => $submission])
                    : null), shouldOpenInNewTab: true)
                ->color('primary')
                ->placeholder(__('No assessment report linked')),
            TextEntry::make('basis_level')
                ->label(__('Diagnosed Severity Level'))
                ->state(self::using($report, fn (AssessmentSubmission $submission): ?string => ($level = $submission->severityLevel()) ? AutismLevelEnum::label($level) : null))
                ->badge()
                ->placeholder('-'),
            TextEntry::make('basis_score')
                ->label(__('Score'))
                ->state(self::using($report, fn (AssessmentSubmission $submission): string => round((float) $submission->performance_accuracy).'%'))
                ->placeholder('-'),
            TextEntry::make('basis_strengths')
                ->label(__('Strengths'))
                ->state(self::using($report, fn (AssessmentSubmission $submission): ?string => $submission->strengths))
                ->placeholder('-'),
            TextEntry::make('basis_improvements')
                ->label(__('Areas for Improvement'))
                ->state(self::using($report, fn (AssessmentSubmission $submission): ?string => $submission->improvements))
                ->placeholder('-'),
            TextEntry::make('basis_recommendations')
                ->label(__('Specialist Recommendations'))
                ->state(self::using($report, fn (AssessmentSubmission $submission): ?string => $submission->recommendations))
                ->placeholder('-')
                ->columnSpanFull(),
        ];
    }

    /**
     * Reports a plan can be based on: ones a specialist has evaluated, newest first.
     *
     * @return array<int, string>
     */
    public static function reportOptions(mixed $childId): array
    {
        if (blank($childId)) {
            return [];
        }

        return AssessmentSubmission::query()
            ->where('child_id', $childId)
            ->whereIn('status', [AssessmentSubmissionStatusEnum::PUBLISHED, AssessmentSubmissionStatusEnum::REVIEWED])
            ->latest()
            ->latest('id')
            ->get()
            ->mapWithKeys(fn (AssessmentSubmission $submission): array => [$submission->id => self::label($submission)])
            ->all();
    }

    /**
     * The report a new plan is based on by default: the child's latest published one.
     */
    public static function defaultReportId(mixed $childId): ?int
    {
        return blank($childId) ? null : Child::query()->find($childId)?->latestPublishedSubmission()?->id;
    }

    public static function label(AssessmentSubmission $submission): string
    {
        return __('Report #:id', ['id' => $submission->id]).' · '.$submission->created_at?->format('Y-m-d').' · '.$submission->status->getLabel();
    }

    /**
     * Wraps a value getter so it runs on the resolved report and gives null when there is none.
     *
     * @param  Closure(Get, mixed): ?AssessmentSubmission  $report
     * @param  Closure(AssessmentSubmission): mixed  $value
     */
    private static function using(Closure $report, Closure $value): Closure
    {
        return function (Get $get, mixed $record) use ($report, $value): mixed {
            $submission = $report($get, $record);

            return $submission ? $value($submission) : null;
        };
    }

    private static function find(mixed $id): ?AssessmentSubmission
    {
        return blank($id) ? null : AssessmentSubmission::query()->find($id);
    }
}
