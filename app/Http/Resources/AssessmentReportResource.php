<?php

namespace App\Http\Resources;

use App\Enums\AutismLevelEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssessmentReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'submission_id' => $this->id,
            'child_id' => $this->child_id,
            'assessment' => [
                'id' => $this->assessment->id,
                'title' => $this->assessment->title,
                'version' => $this->assessment_version,
            ],
            'status' => $this->status,
            'submitted_at' => $this->created_at,
            'report_published_at' => $this->report_published_at,
            'report_updated_at' => $this->report_updated_at,
            'baseline_severity_level' => $this->child->autism_level->value ?? null,
            'diagnosed_severity_level' => $this->severityLevel()?->value,
            'diagnosed_severity_level_label' => $this->severityLevel() ? AutismLevelEnum::label($this->severityLevel()) : null,
            'strengths' => $this->strengths,
            'improvements' => $this->improvements,
            'recommendations' => $this->recommendations,
            'specialist_notes' => $this->specialist_notes,
            'download_url' => route('api.reports.download', ['child' => $this->child_id, 'submission' => $this->id]),
            'attached_file_url' => $this->getFirstMediaUrl('reports') ?: null,
            // Removing full answers payload since report details screen is mostly specialist analysis
        ];
    }
}
