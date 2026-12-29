<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Ingest\Actions\ImportCsvAction;
use App\Domains\Ingest\Models\CodeMapping;
use App\Domains\Ingest\Models\DataSource;
use App\Domains\Ingest\Models\StagingRecord;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Spatie\Activitylog\Models\Activity;

final class IngestController extends Controller
{
    public function sources(): JsonResponse
    {
        $sources = DataSource::query()
            ->with(['syncRuns' => fn ($q) => $q->with('triggeredBy:id,name')->latest('started_at')->limit(5)])
            ->orderBy('name')
            ->get();

        return response()->json(['success' => true, 'data' => $sources]);
    }

    public function updateSource(Request $request, DataSource $source): JsonResponse
    {
        $data = $request->validate([
            'active_channel' => ['sometimes', 'in:manual,import,api'],
            'freshness_sla_hours' => ['sometimes', 'integer', 'min:1', 'max:8760'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $source->update($data);

        activity('ingest')
            ->causedBy($request->user())
            ->performedOn($source)
            ->withProperties($data)
            ->log('Perubahan konfigurasi sumber data');

        return response()->json(['success' => true, 'data' => $source->fresh()]);
    }

    public function import(Request $request, DataSource $source, ImportCsvAction $action): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $run = $action->handle($source, $request->file('file'), $request->user());

        return response()->json(['success' => true, 'data' => $run], 201);
    }

    public function quarantine(Request $request): JsonResponse
    {
        $records = StagingRecord::query()
            ->with([
                'syncRun:id,data_source_id,channel,started_at',
                'syncRun.dataSource:id,code,name',
            ])
            ->where('status', 'quarantined')
            ->when($request->filled('source_code'), static function ($q) use ($request): void {
                $code = (string) $request->string('source_code');
                $q->whereHas('syncRun.dataSource', static fn ($ds) => $ds->where('code', $code));
            })
            ->latest()
            ->limit(100)
            ->get();

        return response()->json(['success' => true, 'data' => $records]);
    }

    public function codeMappings(): JsonResponse
    {
        $mappings = CodeMapping::query()
            ->orderBy('source_code')
            ->orderBy('entity_type')
            ->orderBy('external_code')
            ->get();

        return response()->json(['success' => true, 'data' => $mappings]);
    }

    public function storeCodeMapping(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source_code' => ['required', 'string', 'max:64'],
            'entity_type' => ['required', 'string', 'max:64'],
            'external_code' => ['required', 'string', 'max:120'],
            'internal_id' => ['required', 'uuid'],
        ]);

        $mapping = CodeMapping::query()->updateOrCreate(
            [
                'source_code' => $data['source_code'],
                'entity_type' => $data['entity_type'],
                'external_code' => $data['external_code'],
            ],
            ['internal_id' => $data['internal_id']]
        );

        return response()->json(['success' => true, 'data' => $mapping], 201);
    }

    public function destroyCodeMapping(CodeMapping $mapping): JsonResponse
    {
        $mapping->delete();

        return response()->json(['success' => true]);
    }

    public function templateCsv(DataSource $source): Response
    {
        $headers = match (true) {
            in_array($source->code, ['sp4n_lapor', 'medsos_opd'], true) => [
                ['external_ref', 'title', 'description', 'agency_code', 'district', 'category', 'sentiment', 'status', 'reported_at'],
                ['REF-2026-001', 'Drainase tersumbat di Jalan Pemuda', 'Air menggenang saat hujan lebat', 'DPUPR', 'Padang Barat', '', '', 'open', '2026-12-17'],
            ],
            $source->code === 'sipd' => [
                ['sub_activity_code', 'agency_code', 'fiscal_year', 'period', 'budget_ceiling', 'budget_realized', 'physical_pct', 'planned_pct'],
                ['1.03.02.2.01.0001', 'DPUPR', '2026', 'Q4', '2500000000', '1850000000', '78.5', '82.0'],
            ],
            $source->code === 'ekinerja' => [
                ['indicator_code', 'agency_code', 'name', 'unit', 'target_value', 'realized_value', 'sub_activity_code'],
                ['EKIN-PUPR-02', 'DPUPR', 'Panjang drainase terpelihara', 'meter', '5000', '4100', '1.03.02.2.01.0001'],
            ],
            $source->code === 'layanan' => [
                ['service_code', 'agency_code', 'name', 'monthly_volume', 'avg_completion_minutes', 'sla_minutes', 'complaint_count', 'satisfaction_score'],
                ['SRV-DUKCAPIL-01', 'DISDUKCAPIL', 'Penerbitan KTP Elektronik', '1200', '25', '30', '2', '89.5'],
            ],
            $source->code === 'simpeg' => [
                ['agency_code', 'position_code', 'title', 'echelon', 'nip', 'official_name', 'is_acting_plt', 'appointed_at'],
                ['DPUPR', 'KADIS-DPUPR', 'Kepala Dinas PUPR', 'II.b', '197501012000031001', 'Ir. Contoh Pejabat', '0', '2026-01-05'],
            ],
            default => [
                ['code', 'name', 'district', 'subdistrict', 'latitude', 'longitude', 'potential_idr', 'realized_idr'],
                ['FEAT-001', 'Titik Aset Strategis', 'Padang Barat', 'Rimbo Kaluang', '-0.9244', '100.3622', '100000000', '75000000'],
            ],
        };

        $lines = array_map(static fn (array $row): string => implode(',', array_map(
            static fn (string $cell): string => str_contains($cell, ',') ? '"' . str_replace('"', '""', $cell) . '"' : $cell,
            $row
        )), $headers);

        $csv = implode("\n", $lines) . "\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template_' . $source->code . '.csv"',
        ]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $logs = Activity::query()
            ->with('causer:id,name,email')
            ->when($request->filled('log_name') && $request->string('log_name')->toString() !== 'all', static function ($q) use ($request): void {
                $q->where('log_name', (string) $request->string('log_name'));
            })
            ->latest()
            ->limit(100)
            ->get();

        return response()->json(['success' => true, 'data' => $logs]);
    }
}
