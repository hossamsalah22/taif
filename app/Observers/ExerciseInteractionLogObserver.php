<?php

namespace App\Observers;

use App\Enums\ExerciseTypeEnum;
use App\Filament\Resources\Children\ChildResource;
use App\Models\Admin;
use App\Models\ChildLearningPlan;
use App\Models\ExerciseInteractionLog;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Traits\Localizable;

class ExerciseInteractionLogObserver
{
    use Localizable;

    /**
     * Language the admin panel is used in; notifications are stored as text, so they are written in it.
     */
    public const PANEL_LOCALE = 'ar';

    public function created(ExerciseInteractionLog $log): void
    {
        $this->checkMilestones($log);
    }

    public function updated(ExerciseInteractionLog $log): void
    {
        $this->checkMilestones($log);
    }

    /**
     * Notify admins when a child masters an exercise, linking to the child's progress page.
     */
    protected function checkMilestones(ExerciseInteractionLog $log): void
    {
        if (! $log->is_successful || $log->getOriginal('is_successful')) {
            return;
        }

        $log->loadMissing(['child', 'learningExercise.lesson']);
        $child = $log->child;
        $exercise = $log->learningExercise;

        if (! $child || ! $exercise) {
            return;
        }

        $notification = $this->withLocale(self::PANEL_LOCALE, function () use ($child, $exercise): Notification {
            $planName = ChildLearningPlan::currentFor($child)?->learningPlan?->name;

            return Notification::make()
                ->title(__('Milestone Reached!'))
                ->body(__(':child has successfully mastered :exercise in :lesson within :plan.', [
                    'child' => $child->name,
                    'exercise' => ExerciseTypeEnum::label($exercise->type),
                    'lesson' => $exercise->lesson?->name ?? '-',
                    'plan' => $planName ?? __('a learning plan'),
                ]))
                ->success()
                ->actions([
                    Action::make('view_progress')
                        ->label(__('View child progress'))
                        ->url(ChildResource::getUrl('progress', ['record' => $child], panel: 'admin'))
                        ->markAsRead(),
                ]);
        });

        Admin::all()->each(fn (Admin $admin) => $notification->sendToDatabase($admin));
    }
}
