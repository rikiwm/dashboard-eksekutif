<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Verification\Actions\CompleteFieldVisitAction;
use App\Domains\Verification\Actions\GenerateQuarterlySamplingAction;
use App\Domains\Verification\Actions\UploadEvidenceAction;
use App\Domains\Verification\Models\Evidence;
use App\Domains\Verification\Models\FieldVisit;
use App\Domains\Verification\Models\VerificationCycle;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class VerificationController extends Controller
{
    public function evidences(Request $request): JsonResponse
    {
        $status = $request->filled('verification_status')
            ? (string) $request->string('verification_status')
            : null;

        $evidences = Evidence::query()
            ->with(['checks', 'uploader:id,name', 'reviewer:id,name', 'media'])
            ->when($status !== null && $status !== 'all', static fn ($q) => $q->where('verification_status', $status))
            ->orderByRaw("CASE verification_status WHEN 'pending' THEN 0 WHEN 'needs_clarification' THEN 1 WHEN 'valid' THEN 2 ELSE 3 END")
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(static function (Evidence $evidence): array {
                $media = $evidence->getFirstMedia('attachments');

                return array_merge($evidence->toArray(), [
                    'media_url' => $media?->getUrl(),
                    'thumb_url' => $media !== null && $media->hasGeneratedConversion('thumb')
                        ? $media->getUrl('thumb')
                        : $media?->getUrl(),
                ]);
            });

        return response()->json([
            'success' => true,
            'data' => $evidences,
        ]);
    }

    public function uploadEvidence(Request $request, UploadEvidenceAction $action): JsonResponse
    {
        $data = $request->validate([
            'evidenceable_type' => ['required', 'in:action_plan,indicator_achievement,field_visit'],
            'evidenceable_id' => ['required', 'uuid'],
            'category' => ['required', 'in:before,progress,after,document,survey_report,video,link'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'external_url' => ['nullable', 'url'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'captured_at' => ['nullable', 'date'],
            'file' => ['nullable', 'file', 'max:15360'],
        ]);

        $evidence = $action->handle(
            $data['evidenceable_type'],
            $data['evidenceable_id'],
            $data,
            $request->file('file'),
            $request->user(),
        );

        return response()->json([
            'success' => true,
            'data' => [
                'evidence' => $evidence,
                'media_url' => $evidence->getFirstMediaUrl('evidence_file') ?: null,
                'thumb_url' => $evidence->getFirstMediaUrl('evidence_file', 'thumb') ?: null,
            ],
        ], 201);
    }

    public function reviewEvidence(Request $request, Evidence $evidence): JsonResponse
    {
        if (! $request->user()->can('evidence.review')) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'FORBIDDEN', 'message' => 'Hanya Tim Verifikasi Khusus yang dapat mereviu eviden.', 'details' => []],
            ], 403);
        }

        $data = $request->validate([
            'verification_status' => ['required', 'in:valid,needs_clarification,rejected'],
            'review_note' => ['nullable', 'string'],
        ]);

        $evidence->update([
            'verification_status' => $data['verification_status'],
            'review_note' => $data['review_note'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json(['success' => true, 'data' => $evidence->fresh(['checks', 'reviewer:id,name'])]);
    }

    public function cycles(): JsonResponse
    {
        $cycles = VerificationCycle::query()
            ->withCount('fieldVisits')
            ->orderByDesc('fiscal_year')
            ->orderByDesc('period')
            ->get();

        return response()->json(['success' => true, 'data' => $cycles]);
    }

    public function generateSampling(
        Request $request,
        VerificationCycle $cycle,
        GenerateQuarterlySamplingAction $action,
    ): JsonResponse {
        $visits = $action->handle($cycle, $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => [
                'cycle' => $cycle->fresh(),
                'generated_count' => $visits->count(),
                'visits' => $visits,
            ],
        ]);
    }

    public function visits(Request $request): JsonResponse
    {
        $query = FieldVisit::query()
            ->with(['verifier:id,name', 'requester:id,name', 'cycle:id,fiscal_year,period', 'target']);

        if ($request->filled('visit_mode')) {
            $query->where('visit_mode', (string) $request->string('visit_mode'));
        }
        if ($request->filled('result')) {
            $query->where('result', (string) $request->string('result'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderByDesc('created_at')->get(),
        ]);
    }

    public function requestDynamicVisit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'target_type' => ['required', 'in:action_plan,indicator_achievement,sub_activity,public_service'],
            'target_id' => ['required', 'uuid'],
            'notes' => ['nullable', 'string'],
            'scheduled_date' => ['nullable', 'date'],
        ]);

        $visit = FieldVisit::query()->create([
            'visit_mode' => 'dynamic',
            'target_type' => $data['target_type'],
            'target_id' => $data['target_id'],
            'requested_by' => $request->user()->id,
            'selection_reason' => 'executive_request',
            'risk_score' => 90.0,
            'scheduled_date' => $data['scheduled_date'] ?? now()->addDays(2)->toDateString(),
            'result' => 'pending',
            'notes' => $data['notes'] ?? 'Permintaan verifikasi lapangan dinamis dari pimpinan.',
        ]);

        return response()->json(['success' => true, 'data' => $visit->load(['requester:id,name', 'target'])], 201);
    }

    public function completeVisit(
        Request $request,
        FieldVisit $visit,
        CompleteFieldVisitAction $action,
    ): JsonResponse {
        $data = $request->validate([
            'result' => ['required', 'in:sesuai,sebagian,tidak_sesuai'],
            'verified_value' => ['nullable', 'numeric'],
            'checkin_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'checkin_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'checklist_result' => ['nullable', 'array'],
            'notes' => ['nullable', 'string'],
        ]);

        $updated = $action->handle($visit, $data, $request->user());

        return response()->json(['success' => true, 'data' => $updated]);
    }
}
