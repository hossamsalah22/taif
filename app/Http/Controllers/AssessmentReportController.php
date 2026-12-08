<?php

namespace App\Http\Controllers;

use App\Enums\AssessmentSubmissionStatusEnum;
use App\Http\Resources\AssessmentReportResource;
use App\Models\AssessmentSubmission;
use App\Models\Child;
use App\Services\PdfRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssessmentReportController extends Controller
{
    /**
     * Fetch the assessment report for a specific submission.
     */
    public function show(Request $request, Child $child, AssessmentSubmission $submission): JsonResponse
    {
        if ((int) $child->parent_id !== (int) $request->user()->id || (int) $submission->child_id !== (int) $child->id) {
            return $this->failedResponse(__('Data Not Found'), [], 404);
        }

        if ($submission->status !== AssessmentSubmissionStatusEnum::PUBLISHED) {
            return $this->failedResponse(__('The report is not published yet.'), [], 400);
        }

        $submission->load(['assessment', 'answers.question']);
        $report = (new AssessmentReportResource($submission))->resolve($request);

        // Same envelope as every other endpoint, with "report" kept at the top for app versions that read it there.
        return response()->json([
            'status' => true,
            'message' => __('Report retrieved successfully'),
            'data' => $report,
            'report' => $report,
        ]);
    }

    public function download(Request $request, Child $child, AssessmentSubmission $submission)
    {
        if ((int) $child->parent_id !== (int) $request->user()->id || (int) $submission->child_id !== (int) $child->id) {
            return $this->failedResponse(__('Data Not Found'), [], 404);
        }

        if ($submission->status !== AssessmentSubmissionStatusEnum::PUBLISHED) {
            return $this->failedResponse(__('The report is not published yet.'), [], 400);
        }

        $pdf = PdfRenderer::fromView('reports.assessment', ['submission' => $submission]);

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="assessment-report-'.$submission->id.'.pdf"');
    }
}
