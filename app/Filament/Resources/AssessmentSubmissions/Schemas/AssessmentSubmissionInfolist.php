<?php

namespace App\Filament\Resources\AssessmentSubmissions\Schemas;

use App\Enums\AutismLevelEnum;
use App\Enums\ExerciseTypeEnum;
use App\Filament\Resources\Children\ChildResource;
use App\Models\AssessmentSubmission;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class AssessmentSubmissionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Header Telemetry'))
                    ->schema([
                        TextEntry::make('child.name')
                            ->label(__('Child Profile'))
                            ->weight('bold')
                            ->helperText(fn (AssessmentSubmission $record): ?string => $record->child?->parent?->name
                                ? __('Parent').': '.$record->child->parent->name
                                : null)
                            ->url(fn (AssessmentSubmission $record): ?string => $record->child && ChildResource::canView($record->child)
                                ? ChildResource::getUrl('view', ['record' => $record->child])
                                : null)
                            ->color('primary')
                            ->placeholder('-'),
                        TextEntry::make('attempt_number')
                            ->label(__('Attempt Badge'))
                            ->prefix('#'),
                        TextEntry::make('created_at')
                            ->label(__('Submission Timestamp'))
                            ->dateTime(),
                    ])->columns(3),

                Section::make(__('Specialist Report'))
                    ->schema([
                        TextEntry::make('specialist_notes')
                            ->label(__('Specialist Notes & Diagnostic Summary'))
                            ->html()
                            ->columnSpanFull(),
                        TextEntry::make('diagnosed_severity_level')
                            ->label(__('Diagnosed Severity Level'))
                            ->state(fn (AssessmentSubmission $record): ?AutismLevelEnum => $record->severityLevel())
                            ->formatStateUsing(fn (AutismLevelEnum $state): string => AutismLevelEnum::label($state))
                            ->badge(),
                        TextEntry::make('report_published_at')
                            ->label(__('Published At'))
                            ->dateTime()
                            ->visible(fn (AssessmentSubmission $record): bool => $record->report_published_at !== null),
                        TextEntry::make('report_updated_at')
                            ->label(__('Last updated after publishing'))
                            ->dateTime()
                            ->visible(fn (AssessmentSubmission $record): bool => $record->report_updated_at !== null),
                        TextEntry::make('strengths')
                            ->label(__('Strengths')),
                        TextEntry::make('improvements')
                            ->label(__('Areas for Improvement')),
                        TextEntry::make('recommendations')
                            ->label(__('Specialist Recommendations')),
                        TextEntry::make('report_document')
                            ->label(__('Clinical Report Document'))
                            ->state(function ($record) {
                                return $record->hasMedia('reports') ? __('Download Document') : null;
                            })
                            ->url(fn ($record) => $record->getFirstMediaUrl('reports') ?: null)
                            ->openUrlInNewTab()
                            ->icon('heroicon-o-document-arrow-down')
                            ->color('primary')
                            ->visible(fn ($record) => $record->hasMedia('reports'))
                            ->columnSpanFull(),
                    ])->columns(2),

                Section::make(__('Assessment Answers'))
                    ->schema([
                        RepeatableEntry::make('answers')
                            ->label(__('Answers'))
                            ->schema([
                                TextEntry::make('question.prompt')
                                    ->label(__('Question'))
                                    ->weight('bold')
                                    ->size('lg'),

                                TextEntry::make('question.exercise_type')
                                    ->label(__('Exercise Type'))
                                    ->formatStateUsing(fn ($state) => ExerciseTypeEnum::label($state))
                                    ->badge(),

                                ViewEntry::make('answer_data')
                                    ->label(__('Answer'))
                                    ->view('assessments.assessment_answer'),
                            ]),
                    ])->columnSpanFull(),
            ]);
    }
}
