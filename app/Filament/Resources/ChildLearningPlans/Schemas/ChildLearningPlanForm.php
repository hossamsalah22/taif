<?php

namespace App\Filament\Resources\ChildLearningPlans\Schemas;

use App\Enums\ChildLearningPlanStatusEnum;
use App\Models\LearningPlan;
use Filament\Forms\Components\Select;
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
                    ->preload(),
                Select::make('learning_plan_id')
                    ->label(__('Learning Plan'))
                    ->required()
                    ->relationship('learningPlan', 'name')
                    ->getOptionLabelFromRecordUsing(fn (LearningPlan $record): string => $record->name)
                    ->searchable()
                    ->preload()
                    ->getSearchResultsUsing(fn (string $search): array => self::searchPlans($search)),
                Select::make('status')
                    ->label(__('Status'))
                    ->options(ChildLearningPlanStatusEnum::options())
                    ->required(),
            ]);
    }

    /**
     * Plan names are stored in Arabic and English, so the search looks in both.
     *
     * @return array<int, string>
     */
    private static function searchPlans(string $search): array
    {
        return LearningPlan::query()
            ->where(fn (Builder $query) => $query
                ->where('name->ar', 'like', "%{$search}%")
                ->orWhere('name->en', 'like', "%{$search}%"))
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (LearningPlan $plan): array => [$plan->id => $plan->name])
            ->all();
    }
}
