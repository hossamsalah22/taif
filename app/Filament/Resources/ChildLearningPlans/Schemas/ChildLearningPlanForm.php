<?php

namespace App\Filament\Resources\ChildLearningPlans\Schemas;

use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Models\Child;
use App\Models\ChildLearningPlan;
use App\Models\LearningPlan;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class ChildLearningPlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('child_id')
                    ->label(__('Child'))
                    ->required()
                    ->relationship('child', 'name')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->helperText(fn (Get $get): ?string => ($level = self::childLevel($get('child_id')))
                        ? __('Severity level: :level. Only plans of the same level can be assigned.', ['level' => AutismLevelEnum::label($level)])
                        : null)
                    ->afterStateUpdated(fn (Set $set, mixed $state) => $set('assessment_submission_id', AssessmentBasisSummary::defaultReportId($state))),
                Select::make('assessment_submission_id')
                    ->label(__('Plan based on assessment report'))
                    ->options(fn (Get $get): array => AssessmentBasisSummary::reportOptions($get('child_id')))
                    ->helperText(__("The report whose results this plan answers. The child's latest published report is chosen by default."))
                    ->placeholder(__('No assessment report linked'))
                    ->live()
                    ->rules(fn (Get $get): array => [
                        function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if (filled($value) && ! array_key_exists((int) $value, AssessmentBasisSummary::reportOptions($get('child_id')))) {
                                $fail(__('Choose an evaluated assessment report of this child.'));
                            }
                        },
                    ]),
                Section::make(__('Assessment result'))
                    ->description(__("What the plan's goals should answer, from the chosen report."))
                    ->schema(AssessmentBasisSummary::entries(fromFormState: true))
                    ->columns(3)
                    ->visible(fn (Get $get): bool => filled($get('assessment_submission_id')))
                    ->columnSpanFull(),
                Textarea::make('plan_rationale')
                    ->label(__('Why this plan'))
                    ->helperText(__("Link the plan's goals to the assessment results, e.g. which goal works on which area for improvement."))
                    ->rows(4)
                    ->columnSpanFull(),
                Select::make('learning_plan_id')
                    ->label(__('Learning Plan'))
                    ->required()
                    ->relationship(
                        'learningPlan',
                        'name',
                        fn (Builder $query, Get $get): Builder => $query->when(
                            self::childLevel($get('child_id')),
                            fn (Builder $query, AutismLevelEnum $level): Builder => $query->where('autism_level', $level),
                        ),
                    )
                    ->getOptionLabelFromRecordUsing(fn (LearningPlan $record): string => $record->selectionLabel())
                    ->searchable()
                    ->preload()
                    ->getSearchResultsUsing(fn (string $search, Get $get): array => self::searchPlans($search, self::childLevel($get('child_id'))))
                    ->rules(fn (Get $get, ?ChildLearningPlan $record): array => [
                        function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                            $plan = LearningPlan::find($value);
                            $level = self::childLevel($get('child_id'));

                            if (! $plan) {
                                return;
                            }

                            if ($level && $plan->autism_level !== $level) {
                                $fail(__('This plan is for the :plan level, but the child is at the :child level.', [
                                    'plan' => AutismLevelEnum::label($plan->autism_level),
                                    'child' => AutismLevelEnum::label($level),
                                ]));

                                return;
                            }

                            // An existing assignment keeps working even if its plan content changed later.
                            $isNewPlan = ! $record || (int) $record->learning_plan_id !== (int) $plan->id;

                            if ($isNewPlan && ! $plan->isReadyToAssign()) {
                                $fail(__('Complete the plan content before assigning it:').' '.implode(' ', $plan->contentProblems()));
                            }
                        },
                    ]),
                Select::make('status')
                    ->label(__('Status'))
                    ->options(ChildLearningPlanStatusEnum::options())
                    ->default(ChildLearningPlanStatusEnum::InProgress->value)
                    ->helperText(__('"Completed" is set automatically when the child finishes every goal of the plan. It can only be chosen by hand when progress is 100%.'))
                    ->rules(fn (?ChildLearningPlan $record): array => [
                        function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            if ($value !== ChildLearningPlanStatusEnum::Completed->value) {
                                return;
                            }

                            // Keeping a status the app already set is fine; only a new manual "completed" is checked.
                            if ($record?->status === ChildLearningPlanStatusEnum::Completed) {
                                return;
                            }

                            if (! $record || $record->progressPercentage() < 100) {
                                $fail(__('The plan cannot be marked as completed while its progress is below 100%.'));
                            }
                        },
                    ])
                    ->required(),
            ]);
    }

    private static function childLevel(mixed $childId): ?AutismLevelEnum
    {
        if (blank($childId)) {
            return null;
        }

        return Child::query()->find($childId)?->autism_level;
    }

    /**
     * Plan names are stored in Arabic and English, so the search looks in both.
     *
     * @return array<int, string>
     */
    private static function searchPlans(string $search, ?AutismLevelEnum $level = null): array
    {
        return LearningPlan::query()
            ->where(fn (Builder $query) => $query
                ->where('name->ar', 'like', "%{$search}%")
                ->orWhere('name->en', 'like', "%{$search}%"))
            ->when($level, fn (Builder $query, AutismLevelEnum $level): Builder => $query->where('autism_level', $level))
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (LearningPlan $plan): array => [$plan->id => $plan->selectionLabel()])
            ->all();
    }
}
