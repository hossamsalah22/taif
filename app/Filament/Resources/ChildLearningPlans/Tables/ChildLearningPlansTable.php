<?php

namespace App\Filament\Resources\ChildLearningPlans\Tables;

use App\Enums\AutismLevelEnum;
use App\Enums\ChildLearningPlanStatusEnum;
use App\Filament\Resources\ChildLearningPlans\ChildLearningPlanResource;
use App\Models\ChildLearningPlan;
use App\Models\LearningPlan;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ChildLearningPlansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withExerciseProgress())
            ->columns([
                TextColumn::make('child.name')
                    ->label(__('Child Name'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('learningPlan.name')
                    ->label(__('Assigned Plan Title'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('learning_plan_id')
                    ->label(__('Plan ID'))
                    ->prefix('#')
                    ->sortable(),
                TextColumn::make('child.autism_level')
                    ->label(__('Child Level'))
                    ->formatStateUsing(fn (AutismLevelEnum $state) => AutismLevelEnum::label($state))
                    ->color(fn (AutismLevelEnum $state) => AutismLevelEnum::color($state))
                    ->badge(),
                TextColumn::make('learningPlan.autism_level')
                    ->label(__('Plan Level'))
                    ->formatStateUsing(fn (AutismLevelEnum $state) => AutismLevelEnum::label($state))
                    ->color(fn (AutismLevelEnum $state) => AutismLevelEnum::color($state))
                    ->badge()
                    ->icon(fn (ChildLearningPlan $record): ?string => $record->learningPlan?->autism_level !== $record->child?->autism_level ? 'heroicon-o-exclamation-triangle' : null)
                    ->tooltip(fn (ChildLearningPlan $record): ?string => $record->learningPlan?->autism_level !== $record->child?->autism_level ? __('The plan level does not match the child level.') : null),
                ViewColumn::make('progress')
                    ->label(__('Execution Progress'))
                    ->state(fn (ChildLearningPlan $record): int => $record->progressPercentage())
                    ->view('filament.tables.columns.progress-bar'),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->formatStateUsing(fn ($state) => ChildLearningPlanStatusEnum::label($state))
                    ->color(fn ($state) => ChildLearningPlanStatusEnum::color($state))
                    ->badge(),
                TextColumn::make('created_at')
                    ->label(__('Assigned At'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('Last Updated'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(ChildLearningPlanStatusEnum::options()->all()),
                SelectFilter::make('learning_plan_id')
                    ->label(__('Learning Plan'))
                    ->relationship('learningPlan', 'name')
                    ->getOptionLabelFromRecordUsing(fn (LearningPlan $record): string => $record->name)
                    ->preload(),
                SelectFilter::make('autism_level')
                    ->label(__('Autism Level'))
                    ->options(AutismLevelEnum::options())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'],
                        fn (Builder $query, string $level): Builder => $query->whereRelation('child', 'autism_level', $level),
                    )),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('view_progress')
                    ->label(__('Progress Details'))
                    ->icon('heroicon-o-chart-bar')
                    ->url(fn ($record) => ChildLearningPlanResource::getUrl('progress', ['record' => $record])),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
