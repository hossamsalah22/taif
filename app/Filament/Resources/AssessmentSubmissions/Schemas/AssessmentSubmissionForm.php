<?php

namespace App\Filament\Resources\AssessmentSubmissions\Schemas;

use App\Enums\AutismLevelEnum;
use App\Models\AssessmentSubmission;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class AssessmentSubmissionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Answers Audit Tree'))
                    ->schema([
                        View::make('assessments.assessment_answers_list'),
                    ]),

                Section::make(__('Specialist Report'))
                    ->schema([
                        RichEditor::make('specialist_notes')
                            ->label(__('Specialist Notes & Diagnostic Summary'))
                            ->required()
                            ->minLength(20)
                            ->columnSpanFull(),
                        Select::make('diagnosed_severity_level')
                            ->label(__('Diagnosed Severity Level'))
                            ->options(AutismLevelEnum::options())
                            ->afterStateHydrated(function (Select $component, ?AssessmentSubmission $record): void {
                                $component->state($record?->severityLevel()?->value);
                            })
                            ->required()
                            ->native(false)
                            ->columnSpanFull(),
                        Textarea::make('strengths')
                            ->label(__('Strengths'))
                            ->rows(3),
                        Textarea::make('improvements')
                            ->label(__('Areas for Improvement'))
                            ->rows(3),
                        Textarea::make('recommendations')
                            ->label(__('Specialist Recommendations'))
                            ->rows(3),
                        SpatieMediaLibraryFileUpload::make('report')
                            ->disk('public')
                            ->label(__('Clinical Report Document'))
                            ->collection('reports')
                            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                            ->maxSize(10240)
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }
}
