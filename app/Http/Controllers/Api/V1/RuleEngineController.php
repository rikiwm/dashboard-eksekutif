<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Ingest\Models\SystemSetting;
use App\Domains\RuleEngine\Actions\EvaluateRulesAction;
use App\Domains\RuleEngine\Models\Finding;
use App\Domains\RuleEngine\Models\FindingResponse;
use App\Domains\RuleEngine\Models\RuleDefinition;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RuleEngineController extends Controller
{
    public function rules(): JsonResponse
    {
        $rules = RuleDefinition::query()
            ->withCount(['findings' => fn ($q) => $q->whereIn('status', ['open', 'escalated'])])
            ->orderBy('code')
            ->get();

        return response()->json(['success' => true, 'data' => $rules]);
    }

    public function updateRule(Request $request, RuleDefinition $rule): JsonResponse
    {
        $data = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'is_shadow_mode' => ['sometimes', 'boolean'],
            'severity' => ['sometimes', 'in:low,medium,high,critical'],
            'thresholds' => ['sometimes', 'array'],
            'recommendation_template' => ['sometimes', 'string'],
        ]);

        $rule->update($data);

        return response()->json(['success' => true, 'data' => $rule->fresh()]);
    }

    public function evaluate(EvaluateRulesAction $action): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $action->handle(),
        ]);
    }

    public function findings(Request $request): JsonResponse
    {
        $query = Finding::query()
            ->with(['ruleDefinition:id,code,name,module', 'agency:id,short_name', 'responses.user:id,name']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        } elseif (! $request->boolean('include_shadow', false)) {
            $query->where('status', '!=', 'shadow');
        }
        if ($request->filled('severity')) {
            $query->where('severity', (string) $request->string('severity'));
        }

        return response()->json([
            'success' => true,
            'data' => $query->orderByDesc('impact_score')->orderByDesc('created_at')->get(),
        ]);
    }

    public function respondFinding(Request $request, Finding $finding): JsonResponse
    {
        $data = $request->validate([
            'action_type' => ['required', 'in:clarification,validation_approve,validation_reject,executive_directive'],
            'message' => ['required', 'string', 'min:3'],
        ]);

        $response = FindingResponse::query()->create([
            'finding_id' => $finding->id,
            'user_id' => $request->user()->id,
            'action_type' => $data['action_type'],
            'message' => $data['message'],
        ]);

        $nextStatus = match ($data['action_type']) {
            'clarification' => 'clarified',
            'validation_approve' => 'closed',
            'validation_reject' => 'escalated',
            'executive_directive' => 'escalated',
        };

        $finding->update([
            'status' => $nextStatus,
            'resolved_at' => $nextStatus === 'closed' ? now() : $finding->resolved_at,
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'finding' => $finding->fresh(['responses.user:id,name']),
                'response' => $response,
            ],
        ], 201);
    }

    public function confidenceWeights(): JsonResponse
    {
        $weights = SystemSetting::getJson('confidence_weights', [
            'w1_completeness' => 0.30,
            'w2_validity' => 0.30,
            'w3_consistency' => 0.25,
            'w4_freshness' => 0.15,
            'penalty_high_finding' => 8.0,
            'penalty_critical_finding' => 15.0,
        ]);

        return response()->json(['success' => true, 'data' => $weights]);
    }

    public function updateConfidenceWeights(Request $request): JsonResponse
    {
        if (! $request->user()->can('rule.configure')) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'FORBIDDEN', 'message' => 'Hanya Bappeda / Admin yang berwenang mengkalibrasi bobot skor kepercayaan.', 'details' => []],
            ], 403);
        }

        $data = $request->validate([
            'w1_completeness' => ['required', 'numeric', 'min:0', 'max:1'],
            'w2_validity' => ['required', 'numeric', 'min:0', 'max:1'],
            'w3_consistency' => ['required', 'numeric', 'min:0', 'max:1'],
            'w4_freshness' => ['required', 'numeric', 'min:0', 'max:1'],
            'penalty_high_finding' => ['required', 'numeric', 'min:0', 'max:50'],
            'penalty_critical_finding' => ['required', 'numeric', 'min:0', 'max:50'],
        ]);

        $sum = (float) $data['w1_completeness'] + (float) $data['w2_validity'] + (float) $data['w3_consistency'] + (float) $data['w4_freshness'];
        if (abs($sum - 1.0) > 0.01) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'INVALID_WEIGHT_SUM', 'message' => 'Jumlah w1 + w2 + w3 + w4 harus sama dengan 1.00.', 'details' => []],
            ], 422);
        }

        SystemSetting::query()->updateOrCreate(
            ['key' => 'confidence_weights'],
            [
                'value' => $data,
                'description' => 'Bobot kalkulasi Skor Kepercayaan Data (0-100) yang dapat dikalibrasi oleh Bappeda.',
            ]
        );

        return response()->json(['success' => true, 'data' => $data]);
    }
}
