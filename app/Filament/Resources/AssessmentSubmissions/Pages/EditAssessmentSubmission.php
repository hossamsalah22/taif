<?php

namespace App\Filament\Resources\AssessmentSubmissions\Pages;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Filament\Resources\AssessmentSubmissions\AssessmentSubmissionResource;
use App\Models\AssessmentSubmission;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;

/**
 * @property AssessmentSubmission $record
 */
class EditAssessmentSubmission extends EditRecord
{
    protected static string $resource = AssessmentSubmissionResource::class;

    /**
     * What the parent sees in the report, taken before saving to tell whether the published report changed.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $reportBeforeSave = null;

    public function getTitle(): string
    {
        return __('Evaluate');
    }

    public function getBreadcrumb(): string
    {
        return __('Evaluate');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->isPublished()
            ? __('This report is already published. Saving changes updates it in the parent app and notifies the parent.')
            : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getSaveFormAction(): Action
    {
        $action = parent::getSaveFormAction();

        return $this->isPublished()
            ? $action->label(__('Save and notify parent'))
            : $action;
    }

    /**
     * Same status change as "Evaluate" on the list.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['status'] = $this->getRecord()->statusAfterEvaluation();

        return $data;
    }

    protected function beforeSave(): void
    {
        $this->reportBeforeSave = $this->isPublished() ? $this->reportSnapshot() : null;
    }

    /**
     * A published report the parent can already see was changed: record it and tell the parent.
     */
    protected function afterSave(): void
    {
        if ($this->reportBeforeSave === null) {
            return;
        }

        $this->record->refresh();

        if ($this->reportSnapshot() !== $this->reportBeforeSave) {
            $this->record->notifyReportUpdated();
        }
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return $this->reportBeforeSave !== null && $this->record->wasChanged('report_updated_at')
            ? __('Report updated and the parent was notified')
            : parent::getSavedNotificationTitle();
    }

    /**
     * Back to the submission that was just edited, not the panel-wide default of the list.
     */
    protected function getRedirectUrl(): string
    {
        return AssessmentSubmissionResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    private function isPublished(): bool
    {
        return $this->getRecord()->status === AssessmentSubmissionStatusEnum::PUBLISHED;
    }

    /**
     * @return array<string, mixed>
     */
    private function reportSnapshot(): array
    {
        $record = $this->getRecord();

        return [
            'specialist_notes' => $record->specialist_notes,
            'strengths' => $record->strengths,
            'improvements' => $record->improvements,
            'recommendations' => $record->recommendations,
            'diagnosed_severity_level' => $record->severityLevel()?->value,
            'documents' => $record->media()->where('collection_name', 'reports')->orderBy('id')->pluck('id')->all(),
        ];
    }
}
