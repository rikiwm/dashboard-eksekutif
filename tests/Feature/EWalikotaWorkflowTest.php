<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\AgencyPerformance\Models\AgencyIndicator;
use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SipdNomenclature;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Domains\FlagshipProgram\Models\ProgramActivation;
use App\Domains\FlagshipProgram\Models\ProgramIndicator;
use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\AgencyUnit;
use App\Domains\Verification\Models\Evidence;
use App\Domains\Verification\Models\VerificationCycle;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\FlagshipProgramSeeder;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\SipdNomenclatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EWalikotaWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_executive_dashboard_returns_claim_vs_fact_metrics_and_rule_findings(): void
    {
        $waliKota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($waliKota);

        $response = $this->getJson('/api/v1/dashboard/summary?fiscal_year=2026');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'city_kpis' => [
                        'total_progul',
                        'avg_reported_progress_pct',
                        'avg_verified_progress_pct',
                        'verification_gap_pct',
                        'city_confidence_score',
                        'open_findings_total',
                    ],
                    'progul_comparison',
                    'attention_findings',
                    'agency_ranking',
                    'public_issues_summary',
                    'data_freshness',
                ],
            ]);

        $this->assertGreaterThan(0, $response->json('data.city_kpis.open_findings_total'));
    }

    public function test_progul_activation_enforces_permission_and_locks_targets(): void
    {
        $bappeda = User::query()->where('email', 'bappeda@padang.go.id')->firstOrFail();
        $opPupr = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        $timKhusus = User::query()->where('email', 'timkhusus@padang.go.id')->firstOrFail();

        $program = FlagshipProgram::query()->firstOrFail();
        $draft = FlagshipProgram::query()->create([
            'code' => 'PROGUL-TEST-99',
            'fiscal_year' => 2026,
            'name' => 'Program Uji Aktivasi',
            'lead_agency_id' => $program->lead_agency_id,
            'status' => 'draft',
            'budget_ceiling' => 1_000_000_000,
        ]);

        // Operator OPD cannot activate
        Sanctum::actingAs($opPupr);
        $this->postJson("/api/v1/progul/{$draft->id}/activation", ['status' => 'active'])
            ->assertStatus(422);

        // Tim Khusus has progul.activate delegation permission
        Sanctum::actingAs($timKhusus);
        $this->postJson("/api/v1/progul/{$draft->id}/activation", [
            'status' => 'active',
            'note' => 'Aktivasi delegasi Tim Khusus',
        ])->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertNotNull($draft->fresh()->activated_at);
        $this->assertSame($timKhusus->id, $draft->fresh()->activated_by);

        // Bappeda can revise baseline target and keep version history
        Sanctum::actingAs($bappeda);
        $indicator = ProgramIndicator::query()->where('code', 'IND-BNJ-OUT1')->firstOrFail();
        $this->postJson("/api/v1/indicators/{$indicator->id}/targets/revise", [
            'fiscal_year' => 2026,
            'period' => 'Q4',
            'target_value' => 10.5,
            'revision_reason' => 'Penyesuaian APBD-P 2026',
        ])->assertCreated()
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.is_locked', true);
    }

    public function test_evidence_upload_uses_spatie_media_library_and_detects_geotag_and_duplicate(): void
    {
        Storage::fake('public');

        $opPupr = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        Sanctum::actingAs($opPupr);

        $plan = ActionPlan::query()->whereNotNull('latitude')->firstOrFail();

        $file1 = UploadedFile::fake()->image('bukti1.jpg', 120, 120);
        $rawBytes = (string) file_get_contents($file1->getRealPath());
        $res1 = $this->post('/api/v1/evidences', [
            'evidenceable_type' => 'action_plan',
            'evidenceable_id' => $plan->id,
            'category' => 'progress',
            'title' => 'Foto Di Luar Radius',
            'latitude' => -0.9900, // Far outside 300m radius
            'longitude' => 100.4000,
            'file' => $file1,
        ], ['Accept' => 'application/json']);

        $res1->assertCreated();
        $ev1Id = $res1->json('data.evidence.id');
        $ev1 = Evidence::query()->with(['checks', 'media'])->findOrFail($ev1Id);

        $this->assertCount(1, $ev1->media);
        $this->assertSame('needs_clarification', $ev1->verification_status);
        $this->assertFalse($ev1->checks->firstWhere('check_type', 'geotag')->passed);

        // Upload duplicate binary -> automatically rejected (R-EVD-03)
        $file2 = UploadedFile::fake()->createWithContent('bukti2.jpg', $rawBytes);
        $res2 = $this->post('/api/v1/evidences', [
            'evidenceable_type' => 'action_plan',
            'evidenceable_id' => $plan->id,
            'category' => 'progress',
            'title' => 'Foto Duplikat',
            'latitude' => $plan->latitude,
            'longitude' => $plan->longitude,
            'file' => $file2,
        ], ['Accept' => 'application/json']);

        $res2->assertCreated();
        $ev2 = Evidence::query()->with('checks')->findOrFail($res2->json('data.evidence.id'));
        $this->assertSame('rejected', $ev2->verification_status);
        $this->assertFalse($ev2->checks->firstWhere('check_type', 'duplicate')->passed);
    }

    public function test_tim_khusus_quarterly_sampling_and_field_visit_override_verified_progress(): void
    {
        $timKhusus = User::query()->where('email', 'timkhusus@padang.go.id')->firstOrFail();
        Sanctum::actingAs($timKhusus);

        $cycle = VerificationCycle::query()->where('fiscal_year', 2026)->where('period', 'Q4')->firstOrFail();

        $sampleRes = $this->postJson("/api/v1/verification/cycles/{$cycle->id}/sample");
        $sampleRes->assertOk();
        $this->assertGreaterThan(0, $sampleRes->json('data.generated_count'));

        $plan = ActionPlan::query()->firstOrFail();
        $visitRes = $this->postJson('/api/v1/verification/visits/dynamic', [
            'target_type' => 'action_plan',
            'target_id' => $plan->id,
            'notes' => 'Cek cepat progres fisik',
        ])->assertCreated();

        $visitId = $visitRes->json('data.id');
        $this->postJson("/api/v1/verification/visits/{$visitId}/complete", [
            'result' => 'sebagian',
            'verified_value' => 62.5,
            'checkin_latitude' => $plan->latitude ?? -0.9244,
            'checkin_longitude' => $plan->longitude ?? 100.3622,
            'notes' => 'Baru sebagian terpasang sesuai hasil cek fisik.',
        ])->assertOk()
            ->assertJsonPath('data.result', 'sebagian');

        $this->assertEquals(62.5, $plan->fresh()->verified_progress_pct);
        $this->assertSame('needs_clarification', $plan->fresh()->verification_status);
    }

    public function test_public_read_only_api_for_padang_go_id_enforces_api_key_and_filters_unpublished(): void
    {
        $this->getJson('/api/public/v1/progul')->assertUnauthorized();

        $response = $this->withHeaders([
            'X-API-Key' => 'ewk-padang-public-dev-key-2026',
        ])->getJson('/api/public/v1/progul?fiscal_year=2026');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $codes = collect($response->json('data'))->pluck('code')->all();
        $this->assertContains('PG-06', $codes);
        $this->assertNotContains('PG-01', $codes); // unpublished!
    }

    public function test_gis_endpoint_returns_postgis_geojson_summary_evidences_and_spatial_anomalies(): void
    {
        $waliKota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($waliKota);

        $response = $this->getJson('/api/v1/gis/features');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'summary' => [
                        'total_features',
                        'total_pad_potential_idr',
                        'total_pad_realized_idr',
                        'pad_gap_pct',
                        'progul_total',
                        'issues_total',
                        'issues_near_progul',
                        'evidence_geotagged',
                        'districts',
                        'layer_counts',
                    ],
                    'layers',
                    'progul_points',
                    'issue_points',
                    'evidence_points',
                    'spatial_anomalies',
                ],
            ]);

        $polygonLayer = collect($response->json('data.layers'))->firstWhere('layer', 'batas_wilayah');
        $this->assertNotNull($polygonLayer);
        $this->assertContains($polygonLayer['geometry']['type'] ?? null, ['Polygon', 'MultiPolygon']);
        $this->assertGreaterThan(0, count($response->json('data.spatial_anomalies')));
    }

    public function test_progul_detail_approval_and_public_publish_toggle(): void
    {
        $opPupr = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        $kepalaPupr = User::query()->where('email', 'kepala.pupr@padang.go.id')->firstOrFail();
        $bappeda = User::query()->where('email', 'bappeda@padang.go.id')->firstOrFail();

        $program = FlagshipProgram::query()->where('code', 'PG-06')->firstOrFail();
        $indicator = ProgramIndicator::query()->where('code', 'IND-BNJ-OUT1')->firstOrFail();
        $achievement = $indicator->achievements()->firstOrFail();

        // Operator OPD cannot approve achievement
        Sanctum::actingAs($opPupr);
        $this->postJson("/api/v1/achievements/{$achievement->id}/approve-opd")
            ->assertForbidden();

        // Kepala OPD can approve achievement
        Sanctum::actingAs($kepalaPupr);
        $this->postJson("/api/v1/achievements/{$achievement->id}/approve-opd")
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved_opd');

        // Bappeda can toggle public publish & detail includes findings
        Sanctum::actingAs($bappeda);
        $this->patchJson("/api/v1/progul/{$program->id}/public-publish", ['is_public_published' => false])
            ->assertOk()
            ->assertJsonPath('data.is_public_published', false);

        $this->getJson("/api/v1/progul/{$program->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['findings', 'action_plans', 'indicators', 'policies', 'public_issues']]);
    }

    public function test_agency_performance_returns_scorecards_summary_and_allows_updates(): void
    {
        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        $indexResponse = $this->getJson('/api/v1/agency-performance')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'summary' => [
                        'total_agencies',
                        'total_sub_activities',
                        'overall_financial_pct',
                        'fin_phys_anomaly_count',
                        'total_services',
                        'sla_compliant_count',
                        'sla_breached_count',
                    ],
                    'agencies',
                    'agency_scorecards',
                    'sub_activities',
                    'public_services',
                    'findings',
                ],
            ]);

        $firstSub = $indexResponse->json('data.sub_activities.0');
        $this->assertNotNull($firstSub);
        $this->assertArrayHasKey('fin_phys_gap', $firstSub);
        $this->assertArrayHasKey('is_fin_phys_anomaly', $firstSub);

        $subActivity = SubActivity::query()->firstOrFail();
        $newRealized = round($subActivity->budget_ceiling * 0.80, 2);

        $this->patchJson("/api/v1/agency-performance/sub-activities/{$subActivity->id}", [
            'budget_realized' => $newRealized,
            'physical_pct' => 55.0,
            'planned_pct' => 70.0,
        ])
            ->assertOk()
            ->assertJsonPath('data.financial_pct', 80);

        $service = PublicService::query()->firstOrFail();

        $this->patchJson("/api/v1/agency-performance/services/{$service->id}", [
            'avg_completion_minutes' => $service->sla_minutes + 25,
            'monthly_volume' => 1450,
            'complaint_count' => 12,
            'satisfaction_score' => 78.5,
        ])
            ->assertOk()
            ->assertJsonPath('data.avg_completion_minutes', $service->sla_minutes + 25)
            ->assertJsonPath('data.complaint_count', 12);
    }

    public function test_organization_seeder_loads_official_padang_agencies_and_units_idempotently(): void
    {
        $this->assertSame(44, Agency::query()->count());
        $this->assertSame(158, AgencyUnit::query()->count());
        $this->assertSame(104, AgencyUnit::query()->where('type', 'kelurahan')->count());

        $dinkes = Agency::query()->where('code', '1.02.0.00.0.00.01.0000')->firstOrFail();
        $this->assertTrue($dinkes->is_blud);
        $this->assertSame(27, $dinkes->units()->count());
        $this->assertSame(24, $dinkes->units()->where('type', 'puskesmas')->count());
        $this->assertSame(1, $dinkes->units()->where('type', 'rsud')->count());

        // Re-running OrganizationSeeder must be completely idempotent
        $this->seed(OrganizationSeeder::class);
        $this->assertSame(44, Agency::query()->count());
        $this->assertSame(158, AgencyUnit::query()->count());

        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        $this->getJson('/api/v1/organization')
            ->assertOk()
            ->assertJsonCount(44, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'code', 'name', 'short_name', 'type', 'is_blud', 'units_count', 'units'],
                ],
            ]);
    }

    public function test_flagship_program_seeder_loads_9_progul_and_40_activations_idempotently(): void
    {
        $this->assertSame(9, FlagshipProgram::query()->count());
        $this->assertSame(40, ProgramActivation::query()->count());

        $expectedCounts = [
            'PG-01' => 4,
            'PG-02' => 6,
            'PG-03' => 4,
            'PG-04' => 2,
            'PG-05' => 8,
            'PG-06' => 7,
            'PG-07' => 3,
            'PG-08' => 2,
            'PG-09' => 4,
        ];

        foreach ($expectedCounts as $code => $count) {
            $prog = FlagshipProgram::query()->where('code', $code)->firstOrFail();
            $this->assertSame($count, $prog->activations()->count(), "Activation count mismatch for {$code}");
        }

        // Re-running FlagshipProgramSeeder must be completely idempotent
        $this->seed(FlagshipProgramSeeder::class);
        $this->assertSame(9, FlagshipProgram::query()->count());
        $this->assertSame(40, ProgramActivation::query()->count());

        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        $pg06 = FlagshipProgram::query()->where('code', 'PG-06')->firstOrFail();
        $this->getJson("/api/v1/progul/{$pg06->id}")
            ->assertOk()
            ->assertJsonCount(7, 'data.activations')
            ->assertJsonStructure([
                'data' => [
                    'activations' => ['*' => ['id', 'code', 'name', 'agency']],
                    'action_plans' => ['*' => ['id', 'title', 'activation']],
                ],
            ]);
    }

    public function test_sipd_nomenclature_seeder_loads_hierarchy_idempotently_and_filters_kabkota(): void
    {
        $this->assertSame(9858, SipdNomenclature::query()->count());
        $this->assertSame(8, SipdNomenclature::query()->where('level', 'urusan')->count());
        $this->assertSame(43, SipdNomenclature::query()->where('level', 'bidang')->count());
        $this->assertSame(228, SipdNomenclature::query()->where('level', 'program')->count());
        $this->assertSame(1456, SipdNomenclature::query()->where('level', 'kegiatan')->count());
        $this->assertSame(8123, SipdNomenclature::query()->where('level', 'sub_kegiatan')->count());

        $subDrainase = SubActivity::query()->where('code', '1.03.06.2.01.0012')->firstOrFail();
        $this->assertNotNull($subDrainase->sipd_nomenclature_id);
        $this->assertNotNull($subDrainase->nomenclature?->indicator_name);

        // Re-running SipdNomenclatureSeeder must be completely idempotent
        $this->seed(SipdNomenclatureSeeder::class);
        $this->assertSame(9858, SipdNomenclature::query()->count());

        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        $res = $this->getJson('/api/v1/sipd-nomenclatures?level=sub_kegiatan&bidang_code=1.03&only_kabkota=1')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => ['id', 'code', 'name', 'indicator_name', 'unit', 'is_reguler_kabkota']],
                'meta' => ['current_page', 'total', 'counts_by_level'],
            ]);

        foreach ($res->json('data') as $row) {
            $this->assertTrue($row['is_reguler_kabkota']);
            $this->assertSame('1.03', $row['bidang_code']);
        }
    }

    public function test_progul_m2_validations_achievement_state_machine_and_cross_consistency_rules(): void
    {
        $opPupr = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        $kepalaPupr = User::query()->where('email', 'kepala.pupr@padang.go.id')->firstOrFail();
        $timKhusus = User::query()->where('email', 'timkhusus@padang.go.id')->firstOrFail();
        $pg06 = FlagshipProgram::query()->where('code', 'PG-06')->firstOrFail();

        Sanctum::actingAs($opPupr);

        // 1. Physical action plan requires location & coordinates, and dates within fiscal_year
        $this->postJson("/api/v1/progul/{$pg06->id}/action-plans", [
            'agency_id' => $pg06->lead_agency_id,
            'title' => 'Renaksi Tanpa Lokasi',
            'is_physical' => true,
            'weight_pct' => 10,
            'start_date' => '2026-03-01',
            'due_date' => '2026-12-01',
        ])->assertUnprocessable();

        $this->postJson("/api/v1/progul/{$pg06->id}/action-plans", [
            'agency_id' => $pg06->lead_agency_id,
            'title' => 'Renaksi Luar Tahun Anggaran',
            'is_physical' => false,
            'weight_pct' => 10,
            'start_date' => '2027-01-10',
            'due_date' => '2027-06-01',
        ])->assertUnprocessable();

        // 2. Decreasing ActionPlan progress requires decrease_reason
        $plan = $pg06->actionPlans()->firstOrFail();
        $this->patchJson("/api/v1/action-plans/{$plan->id}/progress", [
            'reported_progress_pct' => max(0, $plan->reported_progress_pct - 10),
        ])->assertUnprocessable();

        $this->patchJson("/api/v1/action-plans/{$plan->id}/progress", [
            'reported_progress_pct' => max(0, $plan->reported_progress_pct - 5),
            'decrease_reason' => 'Koreksi hasil pengukuran ulang volume pekerjaan di lapangan.',
        ])->assertOk();

        // 3. Indicator target Q1-Q4 consistency against ANNUAL
        $this->postJson("/api/v1/progul/{$pg06->id}/indicators", [
            'level' => 'outcome',
            'code' => 'IND-TEST-BAD',
            'name' => 'Indikator Target Tidak Konsisten',
            'unit' => '%',
            'direction' => 'higher_better',
            'aggregation_method' => 'last',
            'targets' => [
                ['period' => 'Q1', 'target_value' => 20],
                ['period' => 'Q2', 'target_value' => 40],
                ['period' => 'Q3', 'target_value' => 60],
                ['period' => 'Q4', 'target_value' => 80],
                ['period' => 'ANNUAL', 'target_value' => 100],
            ],
        ])->assertUnprocessable();

        $indRes = $this->postJson("/api/v1/progul/{$pg06->id}/indicators", [
            'level' => 'outcome',
            'code' => 'IND-TEST-OCM',
            'name' => 'Persentase Kawasan Bebas Genangan',
            'operational_definition' => 'Rasio titik genangan yang tertangani.',
            'measurement_method' => 'Survei lapangan pasca hujan.',
            'unit' => '%',
            'direction' => 'higher_better',
            'aggregation_method' => 'last',
            'targets' => [
                ['period' => 'Q1', 'target_value' => 25],
                ['period' => 'Q2', 'target_value' => 50],
                ['period' => 'Q3', 'target_value' => 75],
                ['period' => 'Q4', 'target_value' => 100],
                ['period' => 'ANNUAL', 'target_value' => 100],
            ],
        ])->assertCreated();

        $targetId = $indRes->json('data.targets.3.id');
        $indId = $indRes->json('data.id');

        // 4. Achievement state machine (§2d): draft -> submitted -> draft -> submitted -> approved_opd -> needs_clarification -> submitted -> approved_opd -> verified_doc
        $achRes = $this->postJson("/api/v1/indicators/{$indId}/achievements", [
            'indicator_target_id' => $targetId,
            'reported_value' => 85,
            'approval_status' => 'draft',
        ])->assertCreated();
        $achId = $achRes->json('data.id');

        $this->postJson("/api/v1/achievements/{$achId}/transition", ['status' => 'submitted'])->assertOk();

        Sanctum::actingAs($kepalaPupr);
        $this->postJson("/api/v1/achievements/{$achId}/transition", [
            'status' => 'draft',
            'note' => 'Lengkapi berita acara terlebih dahulu',
        ])->assertOk()->assertJsonPath('data.approval_status', 'draft');

        Sanctum::actingAs($opPupr);
        $this->postJson("/api/v1/achievements/{$achId}/transition", ['status' => 'submitted'])->assertOk();

        Sanctum::actingAs($kepalaPupr);
        $this->postJson("/api/v1/achievements/{$achId}/transition", ['status' => 'approved_opd'])
            ->assertOk()
            ->assertJsonPath('data.approval_status', 'approved_opd');

        Sanctum::actingAs($timKhusus);
        $this->postJson("/api/v1/achievements/{$achId}/transition", [
            'status' => 'verified_doc',
            'note' => 'Lolos desk review',
        ])->assertOk()->assertJsonPath('data.approval_status', 'verified_doc');

        // 5. Enriched show() & Rule Engine evaluation
        $this->getJson("/api/v1/progul/{$pg06->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'rag_status',
                    'verification_gap',
                    'level_performance',
                    'sipd_budget',
                    'planning_compliance',
                    'cross_consistency_checks',
                    'available_sub_activities',
                ],
            ]);

        $this->postJson('/api/v1/rules/evaluate')->assertOk();
    }

    public function test_agency_performance_m3_ekinerja_r_opd_03_scurve_and_ranking(): void
    {
        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        $res = $this->getJson('/api/v1/agency-performance')
            ->assertOk()
            ->assertJsonCount(4, 'data.s_curve')
            ->assertJsonStructure([
                'data' => [
                    's_curve' => ['*' => ['period', 'planned_pct', 'financial_pct', 'physical_pct', 'verified_physical_pct']],
                    'agency_indicators' => ['*' => ['id', 'code', 'name', 'achievement_pct', 'is_r_opd_03_anomaly']],
                    'agency_scorecards' => ['*' => ['rank', 'confidence_score', 'composite_score', 'ekinerja_avg_pct', 'field_visit_summary']],
                    'sub_activities' => ['*' => ['comparison_mode', 'curve_lag_pct', 'is_curve_lag_anomaly']],
                ],
            ]);

        $ekinPupr = collect($res->json('data.agency_indicators'))->firstWhere('code', 'EKIN-PUPR-01');
        $this->assertNotNull($ekinPupr);
        $this->assertTrue($ekinPupr['is_r_opd_03_anomaly']);

        $ind = AgencyIndicator::query()->where('code', 'EKIN-DISHUB-01')->firstOrFail();
        $this->patchJson("/api/v1/agency-performance/indicators/{$ind->id}", [
            'target_value' => 28,
            'realized_value' => 25,
        ])
            ->assertOk()
            ->assertJsonPath('data.realized_value', 25);

        $this->postJson('/api/v1/rules/evaluate')->assertOk();

        $rOpd03FindingExists = \App\Domains\RuleEngine\Models\Finding::query()
            ->whereHas('ruleDefinition', static fn ($q) => $q->where('code', 'R-OPD-03'))
            ->where('subject_type', 'agency_indicator')
            ->exists();
        $this->assertTrue($rOpd03FindingExists);
    }

    public function test_opd_scoping_blocks_cross_agency_mutations(): void
    {
        $puprUser = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        $pg02 = FlagshipProgram::query()->where('code', 'PG-02')->firstOrFail();

        Sanctum::actingAs($puprUser);

        $this->postJson("/api/v1/progul/{$pg02->id}/action-plans", [
            'agency_id' => $pg02->lead_agency_id,
            'title' => 'Intervensi Lintas OPD Tidak Sah',
            'weight_pct' => 10,
            'start_date' => '2026-01-10',
            'due_date' => '2026-06-30',
        ])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN_OPD_SCOPE');
    }

    public function test_rule_engine_evaluates_all_33_rules_supports_shadow_mode_and_confidence_weights(): void
    {
        $bappeda = User::query()->where('email', 'bappeda@padang.go.id')->firstOrFail();
        Sanctum::actingAs($bappeda);

        $this->postJson('/api/v1/rules/evaluate')->assertOk();

        $rulesRes = $this->getJson('/api/v1/rules')->assertOk();
        $this->assertGreaterThanOrEqual(33, count($rulesRes->json('data')));

        $rule = \App\Domains\RuleEngine\Models\RuleDefinition::query()->where('code', 'R-POL-01')->firstOrFail();
        $this->patchJson("/api/v1/rules/{$rule->id}", [
            'is_shadow_mode' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.is_shadow_mode', true);

        $this->postJson('/api/v1/rules/evaluate')->assertOk();

        $shadowRes = $this->getJson('/api/v1/findings?include_shadow=1&status=shadow')->assertOk();
        $this->assertNotEmpty($shadowRes->json('data'));

        $this->patchJson('/api/v1/settings/confidence-weights', [
            'w1_completeness' => 0.30,
            'w2_validity' => 0.35,
            'w3_consistency' => 0.25,
            'w4_freshness' => 0.10,
            'penalty_high_finding' => 8,
            'penalty_critical_finding' => 15,
        ])
            ->assertOk()
            ->assertJsonPath('data.w2_validity', 0.35);
    }

    public function test_organization_policy_issue_classifier_and_hybrid_csv_ingest_workflows(): void
    {
        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        $agency = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DPUPR')->firstOrFail();

        $posRes = $this->postJson('/api/v1/organization/positions', [
            'agency_id' => $agency->id,
            'code' => 'JAB-DPUPR-TEST',
            'title' => 'Kepala Bidang Drainase & Pengendalian Banjir',
            'echelon' => 'III.a',
        ])->assertCreated();

        $positionId = $posRes->json('data.id');
        $this->postJson("/api/v1/organization/positions/{$positionId}/assign-official", [
            'name' => 'Ir. Budi Santoso, MT',
            'nip' => '197801012005011001',
            'appointed_at' => '2026-01-15',
            'is_acting_plt' => false,
        ])->assertOk();

        $policy = \App\Domains\Policy\Models\PolicyDocument::query()->firstOrFail();
        $pg06 = FlagshipProgram::query()->where('code', 'PG-06')->firstOrFail();
        $this->patchJson("/api/v1/policies/{$policy->id}", [
            'title' => $policy->title,
            'flagship_program_ids' => [$pg06->id],
        ])->assertOk();

        $issueRes = $this->postJson('/api/v1/issues', [
            'source' => 'sp4n_lapor',
            'title' => 'Genangan banjir drainase tersumbat di Siteba',
            'description' => 'Air meluap parah dan jalan rusak saat hujan deras.',
            'district' => 'Nanggalo',
        ])
            ->assertCreated()
            ->assertJsonPath('data.category', 'Infrastruktur & Banjir')
            ->assertJsonPath('data.sentiment', 'negative');

        $issueId = $issueRes->json('data.id');
        $this->patchJson("/api/v1/issues/{$issueId}", [
            'status' => 'in_progress',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress');

        $this->getJson('/api/v1/verification/evidences')->assertOk();

        $source = \App\Domains\Ingest\Models\DataSource::query()->where('code', 'sp4n_lapor')->firstOrFail();
        $csv = "external_ref,title,description,district\nSP4N-TEST-01,Lampu jalan mati total,Penerangan jalan padam gelap di simpang,Padang Barat\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('sp4n.csv', $csv);

        $this->post("/api/v1/ingest/sources/{$source->id}/import", ['file' => $file], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_m0_m10_ingest_quarantine_code_mapping_audit_log_and_public_summary(): void
    {
        $bappeda = User::query()->where('email', 'bappeda@padang.go.id')->firstOrFail();
        Sanctum::actingAs($bappeda);

        $source = \App\Domains\Ingest\Models\DataSource::query()->where('code', 'sipd')->firstOrFail();

        $this->patchJson("/api/v1/ingest/sources/{$source->id}", [
            'active_channel' => 'import',
            'freshness_sla_hours' => 12,
        ])
            ->assertOk()
            ->assertJsonPath('data.freshness_sla_hours', 12);

        $this->get("/api/v1/ingest/sources/{$source->id}/template")
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $agency = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DPUPR')->firstOrFail();
        $mappingRes = $this->postJson('/api/v1/ingest/code-mappings', [
            'source_code' => 'sipd',
            'entity_type' => 'agency',
            'external_code' => 'DINAS-PU-EXT',
            'internal_id' => $agency->id,
        ])->assertCreated();

        $mappingId = $mappingRes->json('data.id');
        $this->getJson('/api/v1/ingest/code-mappings')->assertOk();
        $this->deleteJson("/api/v1/ingest/code-mappings/{$mappingId}")->assertOk();

        $this->getJson('/api/v1/ingest/quarantine')->assertOk();
        $this->getJson('/api/v1/audit-logs')->assertOk();

        $this->getJson('/api/public/v1/summary?fiscal_year=2026', [
            'X-API-Key' => 'ewk-padang-public-dev-key-2026',
        ])
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => [
                    'fiscal_year',
                    'published_programs_count',
                    'avg_verified_progress_pct',
                    'verified_field_count',
                ],
            ]);
    }

    public function test_m4_gis_geojson_import_m3_store_sub_activity_and_m8_dashboard_cache_refresh(): void
    {
        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        $geojson = json_encode([
            'type' => 'FeatureCollection',
            'features' => [
                [
                    'type' => 'Feature',
                    'properties' => [
                        'code' => 'PAD-GEO-TEST-01',
                        'name' => 'Zona Pajak Uji GeoJSON',
                        'district' => 'Padang Barat',
                        'potential_idr' => 500000000,
                        'realized_idr' => 400000000,
                    ],
                    'geometry' => [
                        'type' => 'Point',
                        'coordinates' => [100.3622, -0.9244],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $this->postJson('/api/v1/gis/import-geojson', [
            'layer' => 'potensi_pad',
            'geojson' => $geojson,
        ])
            ->assertCreated()
            ->assertJsonPath('data.imported_count', 1);

        $agency = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DPUPR')->firstOrFail();
        $nom = \App\Domains\AgencyPerformance\Models\SipdNomenclature::query()
            ->where('level', 'sub_kegiatan')
            ->firstOrFail();

        $this->postJson('/api/v1/agency-performance/sub-activities', [
            'agency_id' => $agency->id,
            'sipd_nomenclature_id' => $nom->id,
            'budget_ceiling' => 1500000000,
            'budget_realized' => 750000000,
            'physical_pct' => 52.5,
            'planned_pct' => 60.0,
        ])
            ->assertCreated()
            ->assertJsonPath('data.code', $nom->code);

        $this->getJson('/api/v1/dashboard/summary?fiscal_year=2026&refresh=1')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'generated_at',
                    'city_kpis',
                    'map_points',
                    'agency_ranking',
                ],
            ]);
    }

    public function test_progul_and_activation_multi_opd_and_required_agency_on_action_plan(): void
    {
        $bappeda = User::query()->where('email', 'bappeda@padang.go.id')->firstOrFail();
        Sanctum::actingAs($bappeda);

        $pg06 = FlagshipProgram::query()->where('code', 'PG-06')->firstOrFail();
        $pupr = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DPUPR')->firstOrFail();
        $dishub = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DISHUB')->firstOrFail();
        $dlh = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DLH')->firstOrFail();

        $this->patchJson("/api/v1/progul/{$pg06->id}/agencies", [
            'agency_ids' => [$pupr->id, $dishub->id, $dlh->id],
        ])
            ->assertOk()
            ->assertJsonCount(3, 'data.agencies');

        $actRes = $this->postJson("/api/v1/progul/{$pg06->id}/activations", [
            'code' => 'PG-06.99',
            'name' => 'Aktivasi Lintas OPD Uji',
            'agency_ids' => [$pupr->id, $dlh->id],
        ])
            ->assertCreated()
            ->assertJsonCount(2, 'data.agencies');

        $activationId = $actRes->json('data.id');
        $this->patchJson("/api/v1/activations/{$activationId}/agencies", [
            'agency_ids' => [$pupr->id, $dishub->id, $dlh->id],
        ])
            ->assertOk()
            ->assertJsonCount(3, 'data.agencies');

        // ActionPlan without agency_id must fail 422
        $this->postJson("/api/v1/progul/{$pg06->id}/action-plans", [
            'program_activation_id' => $activationId,
            'title' => 'Renaksi Tanpa OPD Pelaksana',
            'is_physical' => false,
            'weight_pct' => 5,
            'start_date' => '2026-03-01',
            'due_date' => '2026-06-30',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['agency_id']);

        // ActionPlan with valid agency_id succeeds 201 and returns agency relation
        $this->postJson("/api/v1/progul/{$pg06->id}/action-plans", [
            'program_activation_id' => $activationId,
            'agency_id' => $dlh->id,
            'title' => 'Renaksi Kebersihan Kanal Drainase',
            'is_physical' => false,
            'weight_pct' => 5,
            'start_date' => '2026-03-01',
            'due_date' => '2026-06-30',
        ])
            ->assertCreated()
            ->assertJsonPath('data.agency.short_name', 'DLH');
    }

    public function test_gis_kebencanaan_endpoint_and_padang_geojson_boundaries(): void
    {
        $walikota = User::query()->where('email', 'walikota@padang.go.id')->firstOrFail();
        Sanctum::actingAs($walikota);

        \Illuminate\Support\Facades\Http::fake([
            'api.open-meteo.com/*' => \Illuminate\Support\Facades\Http::response([
                'current' => [
                    'temperature_2m' => 26.5,
                    'relative_humidity_2m' => 90,
                    'apparent_temperature' => 32.9,
                    'precipitation' => 0.03,
                    'weather_code' => 51,
                    'wind_speed_10m' => 0.8,
                    'time' => '2026-12-17T10:30',
                ],
                'daily' => [
                    'time' => ['2026-12-17', '2026-12-18'],
                    'weather_code' => [81, 80],
                    'temperature_2m_max' => [27.6, 28.9],
                    'temperature_2m_min' => [25.2, 24.6],
                    'precipitation_sum' => [20.0, 8.7],
                    'precipitation_probability_max' => [100, 86],
                ],
            ], 200),
            'data.bmkg.go.id/*' => \Illuminate\Support\Facades\Http::response([
                'Infogempa' => [
                    'gempa' => [
                        'Tanggal' => '17 Des 2026',
                        'Jam' => '09:00:00 WIB',
                        'Magnitude' => '4.2',
                        'Kedalaman' => '15 km',
                        'Wilayah' => 'Laut Barat Daya Padang',
                        'Potensi' => 'Tidak berpotensi tsunami',
                        'Dirasakan' => 'II Padang',
                        'Coordinates' => '-1.10,99.80',
                    ],
                ],
            ], 200),
            'earthquake.usgs.gov/*' => \Illuminate\Support\Facades\Http::response([
                'features' => [
                    [
                        'id' => 'us-test-01',
                        'properties' => ['mag' => 4.4, 'place' => 'West of Padang', 'time' => 1797470000000, 'url' => 'https://example.com'],
                        'geometry' => ['coordinates' => [99.8, -0.8, 20.4]],
                    ],
                ],
            ], 200),
        ]);

        $this->getJson('/api/v1/gis/kebencanaan?refresh=1')
            ->assertOk()
            ->assertJsonPath('data.geojson.kecamatan_count', 11)
            ->assertJsonPath('data.geojson.kelurahan_count', 104)
            ->assertJsonPath('data.weather.current.temperature', 26.5)
            ->assertJsonCount(1, 'data.earthquakes.nearby');

        $boundaryCount = \App\Domains\Geospatial\Models\GeoFeature::query()
            ->where('layer', 'batas_wilayah')
            ->count();
        $this->assertSame(104, $boundaryCount);
    }

    public function test_action_plan_edit_and_multi_sub_activity_funding_tagging_scoped_by_opd(): void
    {
        $puprUser = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        Sanctum::actingAs($puprUser);

        $pg06 = FlagshipProgram::query()->where('code', 'PG-06')->firstOrFail();
        $pupr = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DPUPR')->firstOrFail();
        $dishub = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DISHUB')->firstOrFail();

        $plan = $pg06->actionPlans()->where('agency_id', $pupr->id)->firstOrFail();

        // 1. Edit Renaksi
        $this->patchJson("/api/v1/action-plans/{$plan->id}", [
            'title' => $plan->title . ' (Revisi)',
            'weight_pct' => $plan->weight_pct,
        ])
            ->assertOk()
            ->assertJsonPath('data.title', $plan->title . ' (Revisi)');

        // 2. Tagging Sub Kegiatan belonging to another OPD (DISHUB) on a DPUPR Renaksi must fail 422
        $dishubSub = \App\Domains\AgencyPerformance\Models\SubActivity::query()
            ->where('agency_id', $dishub->id)
            ->firstOrFail();

        $this->putJson("/api/v1/action-plans/{$plan->id}/sub-activities", [
            'items' => [
                [
                    'sub_activity_id' => $dishubSub->id,
                    'funding_source' => 'APBD Murni',
                ],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);

        // 3. Tagging multiple DPUPR Sub Kegiatan with funding sources succeeds 200
        $puprSubs = \App\Domains\AgencyPerformance\Models\SubActivity::query()
            ->where('agency_id', $pupr->id)
            ->take(2)
            ->get();

        $items = [];
        foreach ($puprSubs as $idx => $sub) {
            $items[] = [
                'sub_activity_id' => $sub->id,
                'funding_source' => $idx === 0 ? 'APBD Murni' : 'DAK Fisik',
                'allocated_budget' => $sub->budget_ceiling,
                'notes' => 'Tagging uji sumber dana',
            ];
        }

        $this->putJson("/api/v1/action-plans/{$plan->id}/sub-activities", ['items' => $items])
            ->assertOk()
            ->assertJsonCount(count($items), 'data.sub_activities');

        $this->getJson("/api/v1/progul/{$pg06->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'sipd_budget' => [
                        'linked_count',
                        'ceiling',
                        'realized',
                        'absorption_pct',
                        'by_funding_source',
                    ],
                ],
            ]);
    }

    public function test_role_management_and_developer_full_access(): void
    {
        // 1. Non-privileged operator_opd cannot access Role Management
        $puprOperator = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        Sanctum::actingAs($puprOperator);
        $this->getJson('/api/v1/roles')->assertForbidden();

        // 2. Developer has Full Access across Gate, AgencyScopeGuard, and RBAC endpoints
        $developer = User::query()->where('email', 'developer@padang.go.id')->firstOrFail();
        Sanctum::actingAs($developer);

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'developer')
            ->assertJsonFragment(['roles.manage']);

        $rolesRes = $this->getJson('/api/v1/roles')->assertOk();
        $rolesRes->assertJsonFragment(['name' => 'developer', 'is_full_access' => true]);

        // Developer can access Bappeda calibration & cross-OPD endpoints
        $this->getJson('/api/v1/settings/confidence-weights')->assertOk();

        // 3. Create custom role, update permissions, protect developer role, then delete custom role
        $createdRole = $this->postJson('/api/v1/roles', [
            'name' => 'auditor_inspektorat',
            'permissions' => ['dashboard.view', 'progul.view'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'auditor_inspektorat');

        $roleId = (int) $createdRole->json('data.id');

        $this->patchJson("/api/v1/roles/{$roleId}", [
            'permissions' => ['dashboard.view', 'progul.view', 'rule.view'],
        ])
            ->assertOk()
            ->assertJsonCount(3, 'data.permissions');

        $devRole = \Spatie\Permission\Models\Role::findByName('developer', 'web');
        $this->patchJson("/api/v1/roles/{$devRole->id}", [
            'permissions' => ['dashboard.view'],
        ])->assertUnprocessable();

        $this->deleteJson("/api/v1/roles/{$roleId}")->assertOk();

        // 4. Create new user & update user role/agency
        $pupr = \App\Domains\Organization\Models\Agency::query()->where('short_name', 'DPUPR')->firstOrFail();
        $newUserRes = $this->postJson('/api/v1/users', [
            'name' => 'Verifikator Uji',
            'email' => 'uji.verifikator@padang.go.id',
            'password' => 'password123',
            'agency_id' => $pupr->id,
            'roles' => ['operator_opd'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.roles.0', 'operator_opd');

        $newUserId = (int) $newUserRes->json('data.id');

        $this->patchJson("/api/v1/users/{$newUserId}/role", [
            'agency_id' => null,
            'roles' => ['tim_khusus'],
        ])
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'tim_khusus')
            ->assertJsonPath('data.agency_id', null);
    }

    public function test_profile_and_password_update(): void
    {
        $user = User::query()->where('email', 'pupr@padang.go.id')->firstOrFail();
        Sanctum::actingAs($user);

        $this->patchJson('/api/v1/auth/profile', [
            'name' => 'Operator PUPR Updated',
            'email' => 'pupr.updated@padang.go.id',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Operator PUPR Updated')
            ->assertJsonPath('data.email', 'pupr.updated@padang.go.id');

        $this->patchJson('/api/v1/auth/password', [
            'current_password' => 'wrong-password',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertUnprocessable();

        $this->patchJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ])->assertOk();
    }
}
