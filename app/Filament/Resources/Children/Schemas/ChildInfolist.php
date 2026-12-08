<?php

namespace App\Filament\Resources\Children\Schemas;

use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Enums\GenderEnum;
use App\Filament\Resources\AssessmentSubmissions\AssessmentSubmissionResource;
use App\Filament\Resources\ChildLearningPlans\ChildLearningPlanResource;
use App\Filament\Resources\ChildLearningPlans\Schemas\AssessmentBasisSummary;
use App\Models\Child;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The child's profile in the dashboard. Assessment and plan fields come from the same records the parent app reads:
 * the latest assessment submission, the latest published report and the current plan assignment.
 */
class ChildInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Basic Child Profile'))
                    ->schema([
                        TextEntry::make('id')->label(__('Child ID')),
                        TextEntry::make('name')->label(__('Child Name')),
                        TextEntry::make('age')->label(__('Age')),
                        TextEntry::make('gender')->label(__('Gender'))
                            ->formatStateUsing(fn ($state) => GenderEnum::label($state))
                            ->color(fn ($state) => GenderEnum::color($state))
                            ->badge(),
                        TextEntry::make('parent.name')->label(__('Linked Parent')),
                        TextEntry::make('created_at')->label(__('Profile Created'))->dateTime(),
                    ])->columns(3),

                Section::make(__('Screening Baseline (Assessment)'))
                    ->schema([
                        TextEntry::make('autism_level')
                            ->label(__('Profile Level'))
                            ->helperText(__('Used to pick the assessment and the plans that can be assigned. Updated automatically when a report is published.'))
                            ->formatStateUsing(fn ($state) => AutismLevelEnum::label($state))
                            ->color(fn ($state) => AutismLevelEnum::color($state))
                            ->badge(),
                        TextEntry::make('diagnosed_level')
                            ->label(__('Diagnosed Level'))
                            ->state(fn (Child $record): ?AutismLevelEnum => $record->latestPublishedSubmission()?->severityLevel())
                            ->formatStateUsing(fn (AutismLevelEnum $state): string => AutismLevelEnum::label($state))
                            ->color(fn (AutismLevelEnum $state): string => AutismLevelEnum::color($state))
                            ->badge()
                            ->placeholder(__('No published report yet'))
                            ->helperText(fn (Child $record): ?string => self::levelsDiffer($record)
                                ? __('Differs from the profile level. The parent app shows this level in the report.')
                                : null)
                            ->icon(fn (Child $record): ?string => self::levelsDiffer($record) ? 'heroicon-o-exclamation-triangle' : null),
                        TextEntry::make('latest_assessment_date')
                            ->label(__('Assessment Date'))
                            ->state(fn (Child $record) => $record->latestAssessmentSubmission()?->created_at)
                            ->dateTime()
                            ->placeholder(__('Not assessed yet')),
                        TextEntry::make('latest_assessment_status')
                            ->label(__('Status'))
                            ->state(fn (Child $record) => $record->latestAssessmentSubmission()?->status)
                            ->badge()
                            ->placeholder('-'),
                        TextEntry::make('latest_assessment_score')
                            ->label(__('Score'))
                            ->state(fn (Child $record): ?string => ($score = $record->latestAssessmentSubmission()?->performance_accuracy) !== null ? $score.'%' : null)
                            ->placeholder('-'),
                        TextEntry::make('latest_assessment_report')
                            ->label(__('Report Link'))
                            ->state(fn (Child $record): ?string => $record->latestAssessmentSubmission() ? __('Open report') : null)
                            ->url(fn (Child $record): ?string => ($submission = $record->latestAssessmentSubmission()) && AssessmentSubmissionResource::canView($submission)
                                ? AssessmentSubmissionResource::getUrl('view', ['record' => $submission])
                                : null)
                            ->color('primary')
                            ->placeholder('-'),
                    ])->columns(3),

                Section::make(__('Active Learning Plan Summary'))
                    ->schema([
                        TextEntry::make('active_plan_package')
                            ->label(__('Plan'))
                            ->state(fn (Child $record): ?string => $record->currentLearningPlan()?->learningPlan?->selectionLabel())
                            ->url(fn (Child $record): ?string => ($assignment = $record->currentLearningPlan()) && ChildLearningPlanResource::canView($assignment)
                                ? ChildLearningPlanResource::getUrl('view', ['record' => $assignment])
                                : null)
                            ->color('primary')
                            ->placeholder(__('No plan assigned')),
                        TextEntry::make('active_plan_status')
                            ->label(__('Status'))
                            ->state(fn (Child $record): ?ChildLearningPlanStatusEnum => $record->currentLearningPlan()?->status)
                            ->formatStateUsing(fn (ChildLearningPlanStatusEnum $state): string => ChildLearningPlanStatusEnum::label($state))
                            ->color(fn (ChildLearningPlanStatusEnum $state): string => ChildLearningPlanStatusEnum::color($state))
                            ->badge()
                            ->placeholder('-'),
                        TextEntry::make('active_plan_progress')
                            ->label(__('Execution Progress'))
                            ->state(fn (Child $record): ?string => ($assignment = $record->currentLearningPlan()) ? $assignment->progressPercentage().'%' : null)
                            ->placeholder('-'),
                        TextEntry::make('active_plan_sessions')
                            ->label(__('Weekly Sessions Count'))
                            ->state(fn (Child $record) => $record->currentLearningPlan()?->learningPlan?->weekly_sessions_count)
                            ->placeholder('-'),
                        TextEntry::make('active_plan_duration')
                            ->label(__('Duration'))
                            ->state(fn (Child $record) => $record->currentLearningPlan()?->learningPlan?->phase_duration)
                            ->placeholder('-'),
                        TextEntry::make('active_plan_assigned_at')
                            ->label(__('Assigned At'))
                            ->state(fn (Child $record) => $record->currentLearningPlan()?->created_at)
                            ->dateTime()
                            ->placeholder('-'),
                        TextEntry::make('active_plan_basis')
                            ->label(__('Plan based on assessment report'))
                            ->state(fn (Child $record): ?string => ($report = $record->currentLearningPlan()?->assessmentSubmission)
                                ? AssessmentBasisSummary::label($report)
                                : null)
                            ->url(fn (Child $record): ?string => ($report = $record->currentLearningPlan()?->assessmentSubmission) && AssessmentSubmissionResource::canView($report)
                                ? AssessmentSubmissionResource::getUrl('view', ['record' => $report])
                                : null)
                            ->color('primary')
                            ->placeholder(__('No assessment report linked')),
                        TextEntry::make('active_plan_rationale')
                            ->label(__('Why this plan'))
                            ->state(fn (Child $record): ?string => $record->currentLearningPlan()?->plan_rationale)
                            ->placeholder('-')
                            ->columnSpan(2),
                    ])
                    ->columns(3),
            ]);
    }

    private static function levelsDiffer(Child $record): bool
    {
        $diagnosed = $record->latestPublishedSubmission()?->severityLevel();

        return $diagnosed !== null && $diagnosed !== $record->autism_level;
    }
}
