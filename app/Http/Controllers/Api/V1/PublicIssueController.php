<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Organization\Services\AgencyScopeGuard;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\PublicIssue\Services\IssueClassifierService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PublicIssueController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PublicIssue::query()
            ->with(['agency:id,short_name', 'flagshipProgram:id,code,name', 'publicService:id,name']);

        if ($request->filled('source')) {
            $query->where('source', (string) $request->string('source'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }
        if ($request->filled('sentiment')) {
            $query->where('sentiment', (string) $request->string('sentiment'));
        }

        $issues = $query->orderByDesc('reported_at')->get();

        $hotspots = PublicIssue::query()
            ->whereIn('status', ['open', 'in_progress', 'reopened'])
            ->whereNotNull('district')
            ->selectRaw('district, category, COUNT(*) as total')
            ->groupBy('district', 'category')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $issues,
            'meta' => [
                'hotspots' => $hotspots,
            ],
        ]);
    }

    public function store(Request $request, IssueClassifierService $classifier): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', 'in:sp4n_lapor,social_media,opd_channel'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'category' => ['nullable', 'string', 'max:64'],
            'sentiment' => ['nullable', 'in:positive,neutral,negative'],
            'agency_id' => ['nullable', 'uuid', 'exists:agencies,id'],
            'flagship_program_id' => ['nullable', 'uuid', 'exists:flagship_programs,id'],
            'public_service_id' => ['nullable', 'uuid', 'exists:public_services,id'],
            'district' => ['nullable', 'string', 'max:80'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $auto = $classifier->classify(
            $data['title'],
            $data['description'],
            $data['category'] ?? null,
            $data['sentiment'] ?? null,
        );

        $issue = PublicIssue::query()->create([
            ...$data,
            'category' => $auto['category'],
            'sentiment' => $auto['sentiment'],
            'agency_id' => $data['agency_id'] ?? $auto['agency_id'],
            'flagship_program_id' => $data['flagship_program_id'] ?? $auto['flagship_program_id'],
            'status' => 'open',
            'reported_at' => now(),
            'sla_due_at' => now()->addDays(5),
            'input_channel' => 'manual',
        ]);

        return response()->json([
            'success' => true,
            'data' => $issue->load(['agency:id,short_name', 'flagshipProgram:id,code,name']),
        ], 201);
    }

    public function update(Request $request, PublicIssue $issue, AgencyScopeGuard $scopeGuard): JsonResponse
    {
        if ($issue->agency_id !== null) {
            $scopeGuard->assertCanAccessAgency($request->user(), $issue->agency_id);
        }

        $data = $request->validate([
            'status' => ['sometimes', 'in:open,in_progress,resolved,reopened'],
            'agency_id' => ['sometimes', 'nullable', 'uuid', 'exists:agencies,id'],
            'flagship_program_id' => ['sometimes', 'nullable', 'uuid', 'exists:flagship_programs,id'],
        ]);

        $issue->update($data);

        return response()->json([
            'success' => true,
            'data' => $issue->fresh(['agency:id,short_name', 'flagshipProgram:id,code,name', 'publicService:id,name']),
        ]);
    }
}
