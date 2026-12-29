<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\FlagshipProgram\Actions\ActivateFlagshipProgramAction;
use App\Domains\FlagshipProgram\Actions\RecalculateProgramMetricsAction;
use App\Domains\FlagshipProgram\Actions\RecordIndicatorAchievementAction;
use App\Domains\FlagshipProgram\Actions\ReviseIndicatorTargetAction;
use App\Domains\FlagshipProgram\Actions\TransitionAchievementStatusAction;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Domains\FlagshipProgram\Models\IndicatorTarget;
use App\Domains\FlagshipProgram\Models\ProgramActivation;
use App\Domains\FlagshipProgram\Models\ProgramIndicator;
use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Services\AgencyScopeGuard;
use App\Domains\RuleEngine\Models\Finding;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class FlagshipProgramController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $fiscalYear = (int) $request->integer('fiscal_year', 2026);
        $query = FlagshipProgram::query()
            ->with([
                'leadAgency:id,code,name,short_name',
                'agencies:id,code,name,short_name',
                'activations.agencies:id,code,name,short_name',
                'picPosition.activeOfficial:id,position_id,name',
                'policies:id,document_type,number,status',
                'indicators:id,flagship_program_id,level',
                'indicators.achievements:id,program_indicator_id,reported_performance_pct,verified_performance_pct,approval_status',
                'actionPlans:id,flagship_program_id,agency_id,sub_activity_id,weight_pct',
                'actionPlans.subActivity:id,budget_ceiling,budget_realized,financial_pct,physical_pct,verified_physical_pct',
                'actionPlans.subActivities:id,agency_id,code,name,budget_ceiling,budget_realized,financial_pct,physical_pct,verified_physical_pct',
            ])
            ->withCount(['activations', 'actionPlans', 'indicators'])
            ->where('fiscal_year', $fiscalYear);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }

        if ($request->filled('verification_status')) {
            $query->where('verification_status', (string) $request->string('verification_status'));
        }

        $programs = $query->orderBy('sort_order')->orderBy('code')->get()->map(function (FlagshipProgram $program): array {
            $summary = $this->buildExecutiveSummary($program);

            return array_merge($program->toArray(), $summary);
        });

        return response()->json([
            'success' => true,
            'data' => $programs,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:flagship_programs,code'],
            'fiscal_year' => ['required', 'integer', 'min:2024', 'max:2035'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'lead_agency_id' => ['required', 'uuid', 'exists:agencies,id'],
            'agency_ids' => ['nullable', 'array'],
            'agency_ids.*' => ['uuid', 'exists:agencies,id'],
            'pic_position_id' => ['nullable', 'uuid', 'exists:positions,id'],
            'budget_ceiling' => ['required', 'numeric', 'min:0'],
            'policy_ids' => ['nullable', 'array'],
            'policy_ids.*' => ['uuid', 'exists:policy_documents,id'],
            'is_public_published' => ['boolean'],
        ]);

        $program = FlagshipProgram::query()->create(collect($data)->except(['policy_ids', 'agency_ids'])->all());
        if (! empty($data['policy_ids'])) {
            $program->policies()->sync($data['policy_ids']);
        }

        $pivotAgencies = [$data['lead_agency_id'] => ['role' => 'lead']];
        foreach ($data['agency_ids'] ?? [] as $agId) {
            if ($agId !== $data['lead_agency_id']) {
                $pivotAgencies[$agId] = ['role' => 'supporting'];
            }
        }
        $program->agencies()->sync($pivotAgencies);

        return response()->json([
            'success' => true,
            'data' => $program->load(['leadAgency', 'agencies:id,code,name,short_name', 'policies']),
        ], 201);
    }

    public function syncProgramAgencies(Request $request, FlagshipProgram $program): JsonResponse
    {
        $data = $request->validate([
            'lead_agency_id' => ['sometimes', 'uuid', 'exists:agencies,id'],
            'agency_ids' => ['required', 'array', 'min:1'],
            'agency_ids.*' => ['uuid', 'exists:agencies,id'],
        ]);

        $leadId = $data['lead_agency_id'] ?? $program->lead_agency_id;
        if (isset($data['lead_agency_id']) && $data['lead_agency_id'] !== $program->lead_agency_id) {
            $program->update(['lead_agency_id' => $leadId]);
        }

        $pivot = [$leadId => ['role' => 'lead']];
        foreach ($data['agency_ids'] as $agId) {
            if ($agId !== $leadId) {
                $pivot[$agId] = ['role' => 'supporting'];
            }
        }
        $program->agencies()->sync($pivot);

        return response()->json([
            'success' => true,
            'data' => $program->fresh(['leadAgency:id,code,name,short_name', 'agencies:id,code,name,short_name']),
        ]);
    }

    public function storeActivation(Request $request, FlagshipProgram $program): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:program_activations,code'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'agency_ids' => ['required', 'array', 'min:1'],
            'agency_ids.*' => ['uuid', 'exists:agencies,id'],
            'is_active' => ['boolean'],
        ]);

        $primaryAgencyId = $data['agency_ids'][0];
        $activation = $program->activations()->create([
            'agency_id' => $primaryAgencyId,
            'code' => $data['code'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'sort_order' => ($program->activations()->max('sort_order') ?? 0) + 1,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $actPivot = [];
        $progSupport = [];
        foreach ($data['agency_ids'] as $idx => $agId) {
            $actPivot[$agId] = ['role' => $idx === 0 ? 'lead' : 'supporting'];
            if ($agId !== $program->lead_agency_id) {
                $progSupport[$agId] = ['role' => 'supporting'];
            }
        }
        $activation->agencies()->sync($actPivot);
        if ($progSupport !== []) {
            $program->agencies()->syncWithoutDetaching($progSupport);
        }

        return response()->json([
            'success' => true,
            'data' => $activation->load(['agency:id,code,short_name', 'agencies:id,code,name,short_name']),
        ], 201);
    }

    public function syncActivationAgencies(Request $request, ProgramActivation $activation): JsonResponse
    {
        $data = $request->validate([
            'agency_ids' => ['required', 'array', 'min:1'],
            'agency_ids.*' => ['uuid', 'exists:agencies,id'],
        ]);

        $primaryAgencyId = $data['agency_ids'][0];
        $activation->update(['agency_id' => $primaryAgencyId]);

        $actPivot = [];
        $progSupport = [];
        $program = $activation->flagshipProgram;
        foreach ($data['agency_ids'] as $idx => $agId) {
            $actPivot[$agId] = ['role' => $idx === 0 ? 'lead' : 'supporting'];
            if ($program !== null && $agId !== $program->lead_agency_id) {
                $progSupport[$agId] = ['role' => 'supporting'];
            }
        }
        $activation->agencies()->sync($actPivot);
        if ($program !== null && $progSupport !== []) {
            $program->agencies()->syncWithoutDetaching($progSupport);
        }

        return response()->json([
            'success' => true,
            'data' => $activation->fresh(['agency:id,code,short_name', 'agencies:id,code,name,short_name']),
        ]);
    }

    public function show(FlagshipProgram $program): JsonResponse
    {
        $program->load([
            'leadAgency',
            'agencies:id,code,name,short_name',
            'picPosition.activeOfficial',
            'activator:id,name',
            'policies',
            'activations' => static fn ($q) => $q->with(['agency:id,code,short_name', 'agencies:id,code,name,short_name'])->withCount('actionPlans')->orderBy('sort_order'),
            'actionPlans.activation:id,code,name',
            'actionPlans.agency:id,code,name,short_name',
            'actionPlans.subActivity:id,agency_id,code,name,budget_ceiling,budget_realized,financial_pct,physical_pct,verified_physical_pct',
            'actionPlans.subActivities:id,agency_id,code,name,budget_ceiling,budget_realized,financial_pct,physical_pct,verified_physical_pct',
            'actionPlans.subActivities.agency:id,short_name',
            'actionPlans.evidences.checks',
            'actionPlans.evidences.media',
            'actionPlans.evidences.uploader:id,name',
            'actionPlans.evidences.reviewer:id,name',
            'actionPlans.fieldVisits.verifier:id,name',
            'indicators.targets' => static fn ($q) => $q->orderByDesc('version')->orderBy('period'),
            'indicators.achievements.target:id,version,period,target_value',
            'indicators.achievements.submitter:id,name',
            'indicators.achievements.evidences.checks',
            'indicators.achievements.evidences.media',
            'publicIssues',
        ]);

        foreach ($program->actionPlans as $plan) {
            foreach ($plan->evidences as $ev) {
                $ev->setAttribute('media_url', $ev->getFirstMediaUrl('evidence_file') ?: null);
                $ev->setAttribute('thumb_url', $ev->getFirstMediaUrl('evidence_file', 'thumb') ?: null);
            }
        }

        foreach ($program->indicators as $ind) {
            foreach ($ind->achievements as $ach) {
                foreach ($ach->evidences as $ev) {
                    $ev->setAttribute('media_url', $ev->getFirstMediaUrl('evidence_file') ?: null);
                    $ev->setAttribute('thumb_url', $ev->getFirstMediaUrl('evidence_file', 'thumb') ?: null);
                }
            }
        }

        $findings = Finding::query()
            ->with(['ruleDefinition:id,code,name,module', 'agency:id,short_name'])
            ->where('subject_type', 'flagship_program')
            ->where('subject_id', $program->id)
            ->orderByDesc('impact_score')
            ->get();

        $agencyIds = collect([$program->lead_agency_id])
            ->merge($program->agencies->pluck('id'))
            ->merge($program->activations->pluck('agency_id'))
            ->merge($program->activations->flatMap(static fn (ProgramActivation $act) => $act->agencies->pluck('id')))
            ->merge($program->actionPlans->pluck('agency_id'))
            ->filter()
            ->unique()
            ->values();

        $availableSubActivities = SubActivity::query()
            ->with('agency:id,short_name')
            ->whereIn('agency_id', $agencyIds)
            ->orderBy('code')
            ->get(['id', 'agency_id', 'code', 'name', 'budget_ceiling', 'budget_realized', 'financial_pct', 'physical_pct']);

        $summary = $this->buildExecutiveSummary($program);

        $payload = array_merge($program->toArray(), $summary, [
            'findings' => $findings->toArray(),
            'cross_consistency_checks' => $this->buildCrossConsistencyChecks($program, $summary),
            'available_sub_activities' => $availableSubActivities->toArray(),
            'all_agencies' => Agency::query()->orderBy('name')->get(['id', 'code', 'name', 'short_name'])->toArray(),
        ]);

        return response()->json([
            'success' => true,
            'data' => $payload,
        ]);
    }

    public function activate(
        Request $request,
        FlagshipProgram $program,
        ActivateFlagshipProgramAction $action,
    ): JsonResponse {
        $data = $request->validate([
            'status' => ['required', 'in:draft,submitted,active,suspended,completed'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $action->handle($program, $data['status'], $request->user(), $data['note'] ?? null);

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function storeActionPlan(
        Request $request,
        FlagshipProgram $program,
        RecalculateProgramMetricsAction $recalculate,
        AgencyScopeGuard $scopeGuard,
    ): JsonResponse {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'program_activation_id' => ['nullable', 'uuid', 'exists:program_activations,id'],
            'agency_id' => ['required', 'uuid', 'exists:agencies,id'],
            'sub_activity_id' => ['nullable', 'uuid', 'exists:sub_activities,id'],
            'funding_source' => ['nullable', 'string', 'max:64'],
            'sub_activities' => ['nullable', 'array'],
            'sub_activities.*.sub_activity_id' => ['required_with:sub_activities', 'uuid', 'exists:sub_activities,id'],
            'sub_activities.*.funding_source' => ['required_with:sub_activities', 'string', 'max:64'],
            'sub_activities.*.allocated_budget' => ['nullable', 'numeric', 'min:0'],
            'sub_activities.*.notes' => ['nullable', 'string', 'max:255'],
            'is_physical' => ['boolean'],
            'location_name' => ['required_if:is_physical,true', 'nullable', 'string', 'max:255'],
            'latitude' => ['required_if:is_physical,true', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_if:is_physical,true', 'nullable', 'numeric', 'between:-180,180'],
            'weight_pct' => ['required', 'numeric', 'min:0.1', 'max:100'],
            'start_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $scopeGuard->assertCanAccessAgency($request->user(), (string) $data['agency_id']);

        $activation = ! empty($data['program_activation_id'])
            ? ProgramActivation::query()->with('agencies:id')->find($data['program_activation_id'])
            : null;
        $allowedProgramAgencyIds = collect([$program->lead_agency_id])
            ->merge($program->agencies()->pluck('agencies.id'))
            ->merge($activation !== null ? [$activation->agency_id, ...$activation->agencies->pluck('id')->all()] : [])
            ->filter()
            ->unique()
            ->all();
        $scopeGuard->assertCanAccessAnyAgency($request->user(), $allowedProgramAgencyIds);

        $startYear = Carbon::parse($data['start_date'])->year;
        $dueYear = Carbon::parse($data['due_date'])->year;
        if ($startYear !== $program->fiscal_year || $dueYear !== $program->fiscal_year) {
            throw ValidationException::withMessages([
                'due_date' => "Jadwal Rencana Aksi harus berada di dalam tahun anggaran {$program->fiscal_year}.",
            ]);
        }

        $taggedItems = collect($data['sub_activities'] ?? []);
        if ($taggedItems->isEmpty() && ! empty($data['sub_activity_id'])) {
            $taggedItems = collect([[
                'sub_activity_id' => $data['sub_activity_id'],
                'funding_source' => $data['funding_source'] ?? 'APBD Murni',
                'allocated_budget' => null,
                'notes' => null,
            ]]);
        }

        if ($taggedItems->isNotEmpty()) {
            $subIds = $taggedItems->pluck('sub_activity_id')->unique()->all();
            $mismatched = SubActivity::query()
                ->whereIn('id', $subIds)
                ->where('agency_id', '!=', $data['agency_id'])
                ->exists();
            if ($mismatched) {
                throw ValidationException::withMessages([
                    'sub_activities' => 'Semua Sub Kegiatan yang ditag harus milik OPD Pelaksana Renaksi.',
                ]);
            }
        }

        $firstSubId = $taggedItems->first()['sub_activity_id'] ?? ($data['sub_activity_id'] ?? null);

        $plan = $program->actionPlans()->create([
            ...collect($data)->except(['funding_source', 'sub_activities'])->all(),
            'sub_activity_id' => $firstSubId,
            'pic_position_id' => $program->pic_position_id,
            'last_reported_at' => now(),
        ]);

        if ($taggedItems->isNotEmpty()) {
            $syncPayload = [];
            foreach ($taggedItems as $item) {
                $syncPayload[$item['sub_activity_id']] = [
                    'funding_source' => $item['funding_source'] ?? 'APBD Murni',
                    'allocated_budget' => $item['allocated_budget'] ?? null,
                    'notes' => $item['notes'] ?? null,
                ];
            }
            $plan->subActivities()->sync($syncPayload);
        }

        $recalculate->handle($program);

        return response()->json([
            'success' => true,
            'data' => $plan->load([
                'agency:id,code,name,short_name',
                'activation:id,code,name',
                'subActivities:id,agency_id,code,name,budget_ceiling,budget_realized,financial_pct,physical_pct',
            ]),
        ], 201);
    }

    public function updateActionPlan(
        Request $request,
        ActionPlan $actionPlan,
        RecalculateProgramMetricsAction $recalculate,
        AgencyScopeGuard $scopeGuard,
    ): JsonResponse {
        $actionPlan->loadMissing(['flagshipProgram.agencies:id', 'activation.agencies:id']);
        $scopeGuard->assertCanAccessAgency($request->user(), $actionPlan->agency_id);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'program_activation_id' => ['nullable', 'uuid', 'exists:program_activations,id'],
            'agency_id' => ['sometimes', 'required', 'uuid', 'exists:agencies,id'],
            'is_physical' => ['sometimes', 'boolean'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'weight_pct' => ['sometimes', 'required', 'numeric', 'min:0.1', 'max:100'],
            'start_date' => ['sometimes', 'required', 'date'],
            'due_date' => ['sometimes', 'required', 'date', 'after_or_equal:start_date'],
        ]);

        if (isset($data['agency_id'])) {
            $scopeGuard->assertCanAccessAgency($request->user(), (string) $data['agency_id']);
        }

        $program = $actionPlan->flagshipProgram;
        if ($program !== null && (isset($data['start_date']) || isset($data['due_date']))) {
            $startYear = Carbon::parse($data['start_date'] ?? $actionPlan->start_date)->year;
            $dueYear = Carbon::parse($data['due_date'] ?? $actionPlan->due_date)->year;
            if ($startYear !== $program->fiscal_year || $dueYear !== $program->fiscal_year) {
                throw ValidationException::withMessages([
                    'due_date' => "Jadwal Rencana Aksi harus berada di dalam tahun anggaran {$program->fiscal_year}.",
                ]);
            }
        }

        $actionPlan->update($data);
        if ($program !== null) {
            $recalculate->handle($program);
        }

        return response()->json([
            'success' => true,
            'data' => $actionPlan->fresh([
                'agency:id,code,name,short_name',
                'activation:id,code,name',
                'subActivities:id,agency_id,code,name,budget_ceiling,budget_realized,financial_pct,physical_pct',
            ]),
        ]);
    }

    public function syncActionPlanSubActivities(
        Request $request,
        ActionPlan $actionPlan,
        AgencyScopeGuard $scopeGuard,
    ): JsonResponse {
        $actionPlan->loadMissing(['flagshipProgram.agencies:id', 'activation.agencies:id']);
        $allowedIds = collect([
            $actionPlan->agency_id,
            $actionPlan->flagshipProgram?->lead_agency_id,
        ])
            ->merge($actionPlan->flagshipProgram?->agencies->pluck('id') ?? [])
            ->filter()
            ->unique()
            ->all();
        $scopeGuard->assertCanAccessAnyAgency($request->user(), $allowedIds);

        if ($actionPlan->agency_id !== null) {
            $scopeGuard->assertCanAccessAgency($request->user(), $actionPlan->agency_id);
        }

        $data = $request->validate([
            'items' => ['present', 'array'],
            'items.*.sub_activity_id' => ['required', 'uuid', 'exists:sub_activities,id'],
            'items.*.funding_source' => ['required', 'string', 'max:64'],
            'items.*.allocated_budget' => ['nullable', 'numeric', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $items = collect($data['items']);
        if ($items->isNotEmpty() && $actionPlan->agency_id !== null) {
            $subIds = $items->pluck('sub_activity_id')->unique()->all();
            $wrongAgencyExists = SubActivity::query()
                ->whereIn('id', $subIds)
                ->where('agency_id', '!=', $actionPlan->agency_id)
                ->exists();

            if ($wrongAgencyExists) {
                throw ValidationException::withMessages([
                    'items' => 'OPD hanya dapat men-tag Sub Kegiatan milik OPD pelaksana Rencana Aksi ini.',
                ]);
            }
        }

        $syncPayload = [];
        foreach ($items as $item) {
            $syncPayload[$item['sub_activity_id']] = [
                'funding_source' => $item['funding_source'],
                'allocated_budget' => $item['allocated_budget'] ?? null,
                'notes' => $item['notes'] ?? null,
            ];
        }

        $actionPlan->subActivities()->sync($syncPayload);
        $actionPlan->update([
            'sub_activity_id' => $items->first()['sub_activity_id'] ?? null,
        ]);

        activity('action_plan')
            ->performedOn($actionPlan)
            ->causedBy($request->user())
            ->withProperties(['tagged_count' => count($syncPayload)])
            ->log('Pembaruan tagging Sub Kegiatan & sumber dana Renaksi');

        return response()->json([
            'success' => true,
            'data' => $actionPlan->fresh([
                'agency:id,code,name,short_name',
                'activation:id,code,name',
                'subActivities:id,agency_id,code,name,budget_ceiling,budget_realized,financial_pct,physical_pct',
                'subActivities.agency:id,short_name',
            ]),
        ]);
    }

    public function updateActionPlanProgress(
        Request $request,
        ActionPlan $actionPlan,
        RecalculateProgramMetricsAction $recalculate,
        AgencyScopeGuard $scopeGuard,
    ): JsonResponse {
        $actionPlan->loadMissing(['flagshipProgram.agencies:id', 'activation.agencies:id']);
        $allowedAgencyIds = collect([
            $actionPlan->agency_id,
            $actionPlan->flagshipProgram?->lead_agency_id,
            $actionPlan->activation?->agency_id,
        ])
            ->merge($actionPlan->flagshipProgram?->agencies->pluck('id') ?? [])
            ->merge($actionPlan->activation?->agencies->pluck('id') ?? [])
            ->filter()
            ->unique()
            ->all();
        $scopeGuard->assertCanAccessAnyAgency($request->user(), $allowedAgencyIds);
        $data = $request->validate([
            'reported_progress_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'status' => ['nullable', 'in:not_started,in_progress,completed,delayed'],
            'decrease_reason' => ['nullable', 'string', 'min:10', 'max:500'],
        ]);

        $newPct = (float) $data['reported_progress_pct'];
        if ($newPct < $actionPlan->reported_progress_pct && empty(trim((string) ($data['decrease_reason'] ?? '')))) {
            throw ValidationException::withMessages([
                'decrease_reason' => 'Progres tidak boleh turun tanpa alasan yang jelas (minimal 10 karakter).',
            ]);
        }

        $actionPlan->update([
            'reported_progress_pct' => $newPct,
            'status' => $data['status'] ?? ($newPct >= 100.0 ? 'completed' : 'in_progress'),
            'last_reported_at' => now(),
        ]);

        if (! empty($data['decrease_reason'])) {
            activity('action_plan')
                ->performedOn($actionPlan)
                ->causedBy($request->user())
                ->withProperties(['decrease_reason' => $data['decrease_reason'], 'new_progress_pct' => $newPct])
                ->log('Penurunan progres Renaksi dengan alasan.');
        }

        $recalculate->handle($actionPlan->flagshipProgram);

        return response()->json(['success' => true, 'data' => $actionPlan->fresh()]);
    }

    public function storeIndicator(Request $request, FlagshipProgram $program): JsonResponse
    {
        $data = $request->validate([
            'level' => ['required', 'in:output,outcome,impact'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:255'],
            'operational_definition' => ['nullable', 'string'],
            'unit' => ['required', 'string', 'max:64'],
            'direction' => ['required', 'in:higher_better,lower_better'],
            'aggregation_method' => ['required', 'in:cumulative,average,last'],
            'measurement_method' => ['nullable', 'string'],
            'targets' => ['nullable', 'array'],
            'targets.*.period' => ['required_with:targets', 'in:Q1,Q2,Q3,Q4,ANNUAL'],
            'targets.*.target_value' => ['required_with:targets', 'numeric'],
        ]);

        if (! empty($data['targets'])) {
            $byPeriod = collect($data['targets'])->pluck('target_value', 'period');
            if ($byPeriod->has(['Q1', 'Q2', 'Q3', 'Q4', 'ANNUAL'])) {
                $q1 = (float) $byPeriod->get('Q1');
                $q2 = (float) $byPeriod->get('Q2');
                $q3 = (float) $byPeriod->get('Q3');
                $q4 = (float) $byPeriod->get('Q4');
                $annual = (float) $byPeriod->get('ANNUAL');
                $method = $data['aggregation_method'];

                $consistent = match ($method) {
                    'cumulative' => abs($q4 - $annual) <= 0.01 || abs(($q1 + $q2 + $q3 + $q4) - $annual) <= 0.01,
                    'average' => abs((($q1 + $q2 + $q3 + $q4) / 4.0) - $annual) <= 0.5,
                    'last' => abs($q4 - $annual) <= 0.01,
                };

                if (! $consistent) {
                    throw ValidationException::withMessages([
                        'targets' => "Target Q1–Q4 tidak konsisten dengan target tahunan ({$annual}) untuk metode agregasi '{$method}'.",
                    ]);
                }
            }
        }

        $indicator = $program->indicators()->create(collect($data)->except('targets')->all());

        foreach ($data['targets'] ?? [] as $t) {
            IndicatorTarget::query()->create([
                'program_indicator_id' => $indicator->id,
                'fiscal_year' => $program->fiscal_year,
                'version' => 1,
                'period' => $t['period'],
                'target_value' => (float) $t['target_value'],
                'is_locked' => $program->status === 'active',
            ]);
        }

        return response()->json(['success' => true, 'data' => $indicator->load('targets')], 201);
    }

    public function reviseTarget(
        Request $request,
        ProgramIndicator $indicator,
        ReviseIndicatorTargetAction $action,
    ): JsonResponse {
        if (! $request->user()->can('target.approve_revision')) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'FORBIDDEN', 'message' => 'Hanya Bappeda yang berwenang menyetujui revisi baseline target.', 'details' => []],
            ], 403);
        }

        $data = $request->validate([
            'fiscal_year' => ['required', 'integer'],
            'period' => ['required', 'in:Q1,Q2,Q3,Q4,ANNUAL'],
            'target_value' => ['required', 'numeric'],
            'revision_reason' => ['required', 'string', 'min:5'],
        ]);

        $target = $action->handle(
            $indicator,
            (int) $data['fiscal_year'],
            $data['period'],
            (float) $data['target_value'],
            $data['revision_reason'],
            $request->user(),
        );

        return response()->json(['success' => true, 'data' => $target], 201);
    }

    public function recordAchievement(
        Request $request,
        ProgramIndicator $indicator,
        RecordIndicatorAchievementAction $action,
        AgencyScopeGuard $scopeGuard,
    ): JsonResponse {
        $indicator->loadMissing([
            'flagshipProgram:id,lead_agency_id',
            'flagshipProgram.agencies:id',
            'flagshipProgram.activations:id,flagship_program_id,agency_id',
            'flagshipProgram.activations.agencies:id',
        ]);
        $scopeGuard->assertCanAccessAnyAgency(
            $request->user(),
            $this->collectProgramAgencyIds($indicator->flagshipProgram),
        );
        $surveyRule = $indicator->level === 'impact' ? ['required', 'string'] : ['nullable', 'string'];

        $data = $request->validate([
            'indicator_target_id' => ['required', 'uuid', 'exists:indicator_targets,id'],
            'reported_value' => ['required', 'numeric'],
            'approval_status' => ['sometimes', 'in:draft,submitted'],
            'notes' => ['nullable', 'string'],
            'survey_metadata' => ['nullable', 'array'],
            'survey_metadata.survey_name' => $surveyRule,
            'survey_metadata.institution' => ['nullable', 'string'],
            'survey_metadata.sample_size' => ['nullable', 'integer', 'min:1'],
            'survey_metadata.survey_date' => ['nullable', 'date'],
        ]);

        $target = IndicatorTarget::query()->findOrFail($data['indicator_target_id']);
        $achievement = $action->handle(
            $indicator,
            $target,
            (float) $data['reported_value'],
            $request->user(),
            $data['survey_metadata'] ?? null,
            $data['notes'] ?? null,
            $data['approval_status'] ?? 'submitted',
        );

        return response()->json(['success' => true, 'data' => $achievement], 201);
    }

    public function approveAchievementOpd(
        Request $request,
        IndicatorAchievement $achievement,
        RecalculateProgramMetricsAction $recalculate,
        AgencyScopeGuard $scopeGuard,
    ): JsonResponse {
        if (! $request->user()->can('achievement.approve_opd')) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'Hanya Kepala OPD yang berwenang menyetujui capaian indikator OPD.',
                    'details' => [],
                ],
            ], 403);
        }

        $achievement->loadMissing([
            'indicator.flagshipProgram:id,lead_agency_id',
            'indicator.flagshipProgram.agencies:id',
            'indicator.flagshipProgram.activations:id,flagship_program_id,agency_id',
            'indicator.flagshipProgram.activations.agencies:id',
        ]);
        $program = $achievement->indicator?->flagshipProgram;
        $scopeGuard->assertCanAccessAnyAgency(
            $request->user(),
            $this->collectProgramAgencyIds($program),
        );

        $achievement->update([
            'approval_status' => 'approved_opd',
            'approved_by_opd' => $request->user()->id,
            'approved_opd_at' => now(),
        ]);

        if ($program !== null) {
            $recalculate->handle($program);
        }

        return response()->json(['success' => true, 'data' => $achievement->fresh()]);
    }

    public function transitionAchievement(
        Request $request,
        IndicatorAchievement $achievement,
        TransitionAchievementStatusAction $action,
        AgencyScopeGuard $scopeGuard,
    ): JsonResponse {
        $achievement->loadMissing([
            'indicator.flagshipProgram:id,lead_agency_id',
            'indicator.flagshipProgram.agencies:id',
            'indicator.flagshipProgram.activations:id,flagship_program_id,agency_id',
            'indicator.flagshipProgram.activations.agencies:id',
        ]);
        $scopeGuard->assertCanAccessAnyAgency(
            $request->user(),
            $this->collectProgramAgencyIds($achievement->indicator?->flagshipProgram),
        );
        $data = $request->validate([
            'status' => ['required', 'in:draft,submitted,approved_opd,desk_reviewed,needs_clarification,verified_doc,verified_field,mismatch'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $action->handle($achievement, $data['status'], $request->user(), $data['note'] ?? null);

        return response()->json(['success' => true, 'data' => $updated]);
    }

    /**
     * Kumpulkan seluruh ID OPD pengampu/pendukung dari Progul dan Aktivasinya.
     *
     * @return array<int, string>
     */
    private function collectProgramAgencyIds(?FlagshipProgram $program): array
    {
        if ($program === null) {
            return [];
        }

        return collect([$program->lead_agency_id])
            ->merge($program->agencies->pluck('id'))
            ->merge($program->activations->pluck('agency_id'))
            ->merge($program->activations->flatMap(static fn (ProgramActivation $activation) => $activation->agencies->pluck('id')))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function togglePublicPublish(
        Request $request,
        FlagshipProgram $program,
    ): JsonResponse {
        $data = $request->validate([
            'is_public_published' => ['required', 'boolean'],
        ]);

        $program->update([
            'is_public_published' => (bool) $data['is_public_published'],
        ]);

        return response()->json(['success' => true, 'data' => $program->fresh()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildExecutiveSummary(FlagshipProgram $program): array
    {
        $gap = round((float) $program->reported_progress_pct - (float) $program->verified_progress_pct, 2);

        $ragStatus = 'green';
        if (
            $program->verification_status === 'mismatch'
            || $program->confidence_score < 60.0
            || $gap > 20.0
        ) {
            $ragStatus = 'red';
        } elseif (
            $program->verification_status === 'needs_clarification'
            || $program->confidence_score < 80.0
            || $gap > 10.0
        ) {
            $ragStatus = 'amber';
        }

        $levelPerformance = [];
        foreach (['output', 'outcome', 'impact'] as $level) {
            $inds = $program->indicators->where('level', $level);
            $achs = $inds->flatMap(static fn ($i) => $i->achievements);
            $levelPerformance[$level] = [
                'count' => $inds->count(),
                'reported_pct' => $achs->isNotEmpty() ? round((float) $achs->avg('reported_performance_pct'), 1) : null,
                'verified_pct' => $achs->whereNotNull('verified_performance_pct')->isNotEmpty()
                    ? round((float) $achs->whereNotNull('verified_performance_pct')->avg('verified_performance_pct'), 1)
                    : null,
            ];
        }

        $linkedFromPivot = $program->actionPlans->flatMap(static fn (ActionPlan $p) => $p->subActivities);
        $linkedFromLegacy = $program->actionPlans->pluck('subActivity')->filter();
        $linkedSubs = $linkedFromPivot->merge($linkedFromLegacy)->unique('id');
        $sipdCeiling = (float) $linkedSubs->sum('budget_ceiling');
        $sipdRealized = (float) $linkedSubs->sum('budget_realized');

        $byFundingSource = [];
        foreach ($linkedFromPivot as $sub) {
            $source = (string) ($sub->pivot?->funding_source ?? 'APBD Murni');
            if (! isset($byFundingSource[$source])) {
                $byFundingSource[$source] = [
                    'funding_source' => $source,
                    'sub_ids' => [],
                    'ceiling' => 0.0,
                    'realized' => 0.0,
                ];
            }
            if (! isset($byFundingSource[$source]['sub_ids'][$sub->id])) {
                $byFundingSource[$source]['sub_ids'][$sub->id] = true;
                $byFundingSource[$source]['ceiling'] += (float) ($sub->pivot?->allocated_budget ?? $sub->budget_ceiling);
                $byFundingSource[$source]['realized'] += (float) $sub->budget_realized;
            }
        }
        $fundingBreakdown = array_values(array_map(static fn (array $row): array => [
            'funding_source' => $row['funding_source'],
            'count' => count($row['sub_ids']),
            'ceiling' => round($row['ceiling'], 2),
            'realized' => round($row['realized'], 2),
        ], $byFundingSource));

        return [
            'verification_gap' => $gap,
            'rag_status' => $ragStatus,
            'level_performance' => $levelPerformance,
            'sipd_budget' => [
                'linked_count' => $linkedSubs->count(),
                'ceiling' => $sipdCeiling,
                'realized' => $sipdRealized,
                'absorption_pct' => $sipdCeiling > 0.0 ? round(($sipdRealized / $sipdCeiling) * 100.0, 1) : 0.0,
                'by_funding_source' => $fundingBreakdown,
            ],
            'planning_compliance' => [
                'has_output' => $program->indicators->where('level', 'output')->isNotEmpty(),
                'has_outcome' => $program->indicators->where('level', 'outcome')->isNotEmpty(),
                'weight_total' => round((float) $program->actionPlans->sum('weight_pct'), 1),
                'has_policy' => $program->policies->where('status', 'active')->isNotEmpty(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<int, array{code: string, severity: string, message: string}>
     */
    private function buildCrossConsistencyChecks(FlagshipProgram $program, array $summary): array
    {
        $alerts = [];
        $levels = $summary['level_performance'];
        $compliance = $summary['planning_compliance'];
        $sipd = $summary['sipd_budget'];

        if (! $compliance['has_output'] || ! $compliance['has_outcome']) {
            $alerts[] = [
                'code' => 'PLAN-IND',
                'severity' => 'warning',
                'message' => 'Perencanaan (§2b): Setiap Progul idealnya memiliki minimal 1 indikator Output dan 1 indikator Outcome.',
            ];
        }

        if ($program->actionPlans->isNotEmpty() && abs((float) $compliance['weight_total'] - 100.0) > 0.1) {
            $alerts[] = [
                'code' => 'PLAN-WGT',
                'severity' => 'warning',
                'message' => "Total bobot Renaksi saat ini {$compliance['weight_total']}% (target 100%).",
            ];
        }

        $outReported = $levels['output']['reported_pct'] ?? null;
        if ($outReported !== null && $outReported >= 90.0 && $program->verified_progress_pct < 80.0) {
            $alerts[] = [
                'code' => 'R-PRG-09',
                'severity' => 'destructive',
                'message' => "Indikator Output diklaim {$outReported}%, namun progres terverifikasi Renaksi pendukung baru {$program->verified_progress_pct}%.",
            ];
        }

        $outcomeReported = $levels['outcome']['reported_pct'] ?? null;
        if ($outcomeReported !== null && $outReported !== null && $outcomeReported - $outReported > 20.0) {
            $alerts[] = [
                'code' => 'CROSS-OUT',
                'severity' => 'warning',
                'message' => "Anomali (§2e): Outcome ({$outcomeReported}%) melampaui Output ({$outReported}%). Perlu klarifikasi definisi operasional.",
            ];
        }

        if ($sipd['linked_count'] > 0 && ($sipd['absorption_pct'] - $program->verified_progress_pct) > 25.0) {
            $alerts[] = [
                'code' => 'R-OPD-02',
                'severity' => 'destructive',
                'message' => "Serapan anggaran SIPD ({$sipd['absorption_pct']}%) melampaui progres fisik terverifikasi ({$program->verified_progress_pct}%) > 25 poin.",
            ];
        }

        return $alerts;
    }
}
