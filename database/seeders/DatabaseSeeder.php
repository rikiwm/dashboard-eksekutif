<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\AgencyPerformance\Models\Activity;
use App\Domains\AgencyPerformance\Models\AgencyIndicator;
use App\Domains\AgencyPerformance\Models\AgencyProgram;
use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SipdNomenclature;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\AgencyPerformance\Models\SubActivityPeriodSnapshot;
use App\Domains\FlagshipProgram\Actions\RecalculateProgramMetricsAction;
use App\Domains\FlagshipProgram\Actions\RecordIndicatorAchievementAction;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\FlagshipProgram\Models\IndicatorTarget;
use App\Domains\FlagshipProgram\Models\ProgramActivation;
use App\Domains\FlagshipProgram\Models\ProgramIndicator;
use App\Domains\Geospatial\Models\GeoFeature;
use App\Domains\Ingest\Models\DataSource;
use App\Domains\Ingest\Models\SystemSetting;
use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\Official;
use App\Domains\Organization\Models\Position;
use App\Domains\Policy\Models\PolicyDocument;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\RuleEngine\Actions\EvaluateRulesAction;
use App\Domains\Verification\Models\Evidence;
use App\Domains\Verification\Models\EvidenceCheck;
use App\Domains\Verification\Models\FieldVisit;
use App\Domains\Verification\Models\VerificationCycle;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Permissions & Roles
        $permissions = [
            'dashboard.view',
            'progul.view',
            'progul.create',
            'progul.update',
            'progul.activate',
            'target.approve_revision',
            'achievement.submit',
            'achievement.approve_opd',
            'evidence.upload',
            'evidence.review',
            'verification.sample',
            'verification.conduct',
            'verification.request_dynamic',
            'agency_performance.view',
            'gis.view',
            'gis.manage',
            'issue.view',
            'issue.manage',
            'policy.view',
            'policy.manage',
            'organization.view',
            'organization.manage',
            'rule.view',
            'rule.configure',
            'finding.clarify',
            'finding.direct',
            'ingest.manage',
            'users.manage',
            'roles.manage',
        ];

        foreach ($permissions as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $roleMatrix = [
            'wali_kota' => [
                'dashboard.view', 'progul.view', 'progul.activate', 'verification.request_dynamic',
                'agency_performance.view', 'gis.view', 'issue.view', 'policy.view',
                'organization.view', 'rule.view', 'finding.direct',
            ],
            'sekda' => [
                'dashboard.view', 'progul.view', 'progul.activate', 'verification.request_dynamic',
                'agency_performance.view', 'gis.view', 'issue.view', 'policy.view',
                'organization.view', 'rule.view', 'finding.direct',
            ],
            'admin_bappeda' => [
                'dashboard.view', 'progul.view', 'progul.create', 'progul.update', 'progul.activate',
                'target.approve_revision', 'agency_performance.view', 'gis.view', 'issue.view',
                'issue.manage', 'policy.view', 'policy.manage', 'organization.view', 'rule.view',
                'rule.configure', 'ingest.manage',
            ],
            'operator_opd' => [
                'dashboard.view', 'progul.view', 'progul.update', 'achievement.submit',
                'evidence.upload', 'agency_performance.view', 'gis.view', 'issue.view',
                'policy.view', 'finding.clarify', 'ingest.manage',
            ],
            'kepala_opd' => [
                'dashboard.view', 'progul.view', 'achievement.approve_opd', 'agency_performance.view',
                'gis.view', 'issue.view', 'policy.view', 'finding.clarify',
            ],
            'tim_khusus' => [
                'dashboard.view', 'progul.view', 'progul.activate', 'evidence.review',
                'verification.sample', 'verification.conduct', 'verification.request_dynamic',
                'agency_performance.view', 'gis.view', 'issue.view', 'policy.view',
                'organization.view', 'rule.view',
            ],
            'admin_diskominfo' => $permissions,
            'developer' => $permissions,
        ];

        foreach ($roleMatrix as $roleName => $perms) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($perms);
        }

        // 2. System Settings (Confidence Score Weights)
        SystemSetting::query()->updateOrCreate(
            ['key' => 'confidence_weights'],
            [
                'value' => [
                    'w1_completeness' => 0.30,
                    'w2_validity' => 0.30,
                    'w3_consistency' => 0.25,
                    'w4_freshness' => 0.15,
                    'penalty_high_finding' => 8.0,
                    'penalty_critical_finding' => 15.0,
                ],
                'description' => 'Bobot kalkulasi Skor Kepercayaan Data (0-100) yang dapat dikalibrasi oleh Bappeda.',
            ]
        );

        // 3. Rule Definitions (33 rules)
        $this->call(RuleDefinitionSeeder::class);

        // 4. Agencies, Positions & Officials (Kota Padang - 44 OPD resmi via OrganizationSeeder)
        $this->call(OrganizationSeeder::class);

        $bappeda = Agency::query()->where('code', '5.01.5.05.0.00.01.0000')->firstOrFail();
        $pupr = Agency::query()->where('code', '1.03.1.04.0.00.02.0000')->firstOrFail();
        $dishub = Agency::query()->where('code', '2.15.1.03.0.00.02.0000')->firstOrFail();
        $disdik = Agency::query()->where('code', '1.01.2.22.0.00.01.0000')->firstOrFail();
        $bapenda = Agency::query()->where('code', '5.02.0.00.0.00.02.0000')->firstOrFail();
        $dukcapil = Agency::query()->where('code', '2.12.0.00.0.00.01.0000')->firstOrFail();
        $diskominfo = Agency::query()->where('code', '2.16.2.20.2.21.03.0000')->firstOrFail();

        $posKadisPupr = Position::query()->updateOrCreate(['agency_id' => $pupr->id, 'code' => 'KADIS-PUPR'], ['title' => 'Kepala Dinas PUPR', 'echelon' => 'II.b']);
        $posKabidDrainase = Position::query()->updateOrCreate(['agency_id' => $pupr->id, 'code' => 'KABID-SDA'], ['title' => 'Kepala Bidang Sumber Daya Air & Drainase', 'echelon' => 'III.a']);
        $posKadisDishub = Position::query()->updateOrCreate(['agency_id' => $dishub->id, 'code' => 'KADIS-DISHUB'], ['title' => 'Kepala Dinas Perhubungan', 'echelon' => 'II.b', 'is_acting_plt' => true, 'acting_since' => now()->subDays(120)]);
        $posKadisDisdik = Position::query()->updateOrCreate(['agency_id' => $disdik->id, 'code' => 'KADIS-DISDIK'], ['title' => 'Kepala Dinas Pendidikan dan Kebudayaan', 'echelon' => 'II.b']);
        $posKabanBapenda = Position::query()->updateOrCreate(['agency_id' => $bapenda->id, 'code' => 'KABAN-BAPENDA'], ['title' => 'Kepala Badan Pendapatan Daerah', 'echelon' => 'II.b']);
        $posKadisDukcapil = Position::query()->updateOrCreate(['agency_id' => $dukcapil->id, 'code' => 'KADIS-DUKCAPIL'], ['title' => 'Kepala Dinas Dukcapil', 'echelon' => 'II.b']);

        $offPupr = Official::query()->updateOrCreate(['nip' => '197504122000031002'], ['agency_id' => $pupr->id, 'position_id' => $posKadisPupr->id, 'name' => 'Ir. Tri Hadiyanto, MT', 'email' => 'kepala.pupr@padang.go.id', 'appointed_at' => '2024-02-01']);
        Official::query()->updateOrCreate(['nip' => '198006152006041005'], ['agency_id' => $pupr->id, 'position_id' => $posKabidDrainase->id, 'name' => 'Hendra Wijaya, ST', 'email' => 'sda.pupr@padang.go.id', 'appointed_at' => '2024-05-10']);
        Official::query()->updateOrCreate(['nip' => '197809102002121004'], ['agency_id' => $dishub->id, 'position_id' => $posKadisDishub->id, 'name' => 'Ances Kurniawan (Plt)', 'email' => 'dishub@padang.go.id', 'appointed_at' => now()->subDays(120)->toDateString()]);
        Official::query()->updateOrCreate(['nip' => '197211201998032001'], ['agency_id' => $disdik->id, 'position_id' => $posKadisDisdik->id, 'name' => 'Yopi Krislova, SH, MM', 'email' => 'disdik@padang.go.id', 'appointed_at' => '2023-08-15']);
        Official::query()->updateOrCreate(['nip' => '197603012001121003'], ['agency_id' => $bapenda->id, 'position_id' => $posKabanBapenda->id, 'name' => 'Yosefriawan, SE, MM', 'email' => 'bapenda@padang.go.id', 'appointed_at' => '2024-01-12']);
        Official::query()->updateOrCreate(['nip' => '197901222005012002'], ['agency_id' => $dukcapil->id, 'position_id' => $posKadisDukcapil->id, 'name' => 'Teddy Antonius, S.STP', 'email' => 'dukcapil@padang.go.id', 'appointed_at' => '2024-03-01']);

        // 5. Users
        $password = Hash::make('password');
        $waliKota = User::query()->updateOrCreate(['email' => 'walikota@padang.go.id'], ['name' => 'Wali Kota Padang', 'password' => $password]);
        $waliKota->syncRoles(['wali_kota']);

        $sekda = User::query()->updateOrCreate(['email' => 'sekda@padang.go.id'], ['name' => 'Sekretaris Daerah Kota Padang', 'password' => $password]);
        $sekda->syncRoles(['sekda']);

        $adminBappeda = User::query()->updateOrCreate(['email' => 'bappeda@padang.go.id'], ['name' => 'Admin Bappeda', 'password' => $password, 'agency_id' => $bappeda->id]);
        $adminBappeda->syncRoles(['admin_bappeda']);

        $timKhusus = User::query()->updateOrCreate(['email' => 'timkhusus@padang.go.id'], ['name' => 'Koordinator Tim Khusus Verifikasi', 'password' => $password]);
        $timKhusus->syncRoles(['tim_khusus']);

        $opPupr = User::query()->updateOrCreate(['email' => 'pupr@padang.go.id'], ['name' => 'Operator Dinas PUPR', 'password' => $password, 'agency_id' => $pupr->id]);
        $opPupr->syncRoles(['operator_opd']);

        $kepalaPupr = User::query()->updateOrCreate(['email' => 'kepala.pupr@padang.go.id'], ['name' => $offPupr->name, 'password' => $password, 'agency_id' => $pupr->id, 'position_id' => $posKadisPupr->id, 'official_id' => $offPupr->id]);
        $kepalaPupr->syncRoles(['kepala_opd']);

        $adminKominfo = User::query()->updateOrCreate(['email' => 'diskominfo@padang.go.id'], ['name' => 'Admin Diskominfo', 'password' => $password, 'agency_id' => $diskominfo->id]);
        $adminKominfo->syncRoles(['admin_diskominfo']);

        $developer = User::query()->updateOrCreate(['email' => 'developer@padang.go.id'], ['name' => 'Developer Full Access', 'password' => $password]);
        $developer->syncRoles(['developer']);

        // 6. Policy Documents (M1)
        $perwakoBanjir = PolicyDocument::query()->updateOrCreate(
            ['document_type' => 'perwako', 'number' => 'Perwako No. 14 Tahun 2026'],
            [
                'title' => 'Percepatan Pengendalian Banjir dan Revitalisasi Drainase Terpadu Kota Padang',
                'issued_date' => '2026-01-15',
                'effective_until' => '2027-12-31',
                'status' => 'active',
                'summary' => 'Dasar hukum pelaksanaan Progul Padang Bebas Banjir di 6 kawasan prioritas.',
                'created_by' => $adminBappeda->id,
            ]
        );

        $skTransPadang = PolicyDocument::query()->updateOrCreate(
            ['document_type' => 'sk', 'number' => 'SK Wali Kota No. 88 Tahun 2026'],
            [
                'title' => 'Modernisasi Koridor Trans Padang dan Digitalisasi Retribusi Parkir',
                'issued_date' => '2026-02-01',
                'effective_until' => '2026-12-31',
                'status' => 'active',
                'summary' => 'Penetapan koridor prioritas Trans Padang & integrasi e-parkir QRIS.',
                'created_by' => $adminBappeda->id,
            ]
        );

        $juknisSmart = PolicyDocument::query()->updateOrCreate(
            ['document_type' => 'juknis', 'number' => 'Juknis No. 05/DISDIK/2026'],
            [
                'title' => 'Petunjuk Teknis Padang Smart School dan Beasiswa Siswa Kurang Mampu',
                'issued_date' => '2026-01-20',
                'effective_until' => '2027-06-30',
                'status' => 'active',
                'summary' => 'Standar verifikasi penerima beasiswa dan digitalisasi 45 sekolah negeri.',
                'created_by' => $adminBappeda->id,
            ]
        );

        // 7. Agency Performance (M3: Nomenklatur SIPD + Programs, Activities, SubActivities, PublicServices)
        $this->call(SipdNomenclatureSeeder::class);

        $sipdMap = SipdNomenclature::query()
            ->whereIn('code', [
                '1.03.06',
                '1.03.06.2.01',
                '1.03.06.2.01.0012',
                '1.03.06.2.01.0020',
                '2.15.02',
                '2.15.02.2.01',
                '2.15.02.2.01.0001',
                '1.01.02',
                '1.01.02.2.01',
                '1.01.02.2.01.0006',
            ])
            ->pluck('id', 'code');

        $apPupr = AgencyProgram::query()->updateOrCreate(
            ['agency_id' => $pupr->id, 'fiscal_year' => 2026, 'code' => '1.03.06'],
            [
                'sipd_nomenclature_id' => $sipdMap['1.03.06'] ?? null,
                'name' => 'Program Pengelolaan dan Pengembangan Sistem Drainase',
                'budget_ceiling' => 42_500_000_000,
            ]
        );
        $actDrainase = Activity::query()->updateOrCreate(
            ['agency_program_id' => $apPupr->id, 'code' => '1.03.06.2.01'],
            [
                'sipd_nomenclature_id' => $sipdMap['1.03.06.2.01'] ?? null,
                'name' => 'Pengelolaan dan Pengembangan Sistem Drainase yang Terhubung Langsung dengan Sungai',
                'budget_ceiling' => 35_000_000_000,
            ]
        );
        $subDrainaseUtara = SubActivity::query()->updateOrCreate(
            ['activity_id' => $actDrainase->id, 'code' => '1.03.06.2.01.0012'],
            [
                'sipd_nomenclature_id' => $sipdMap['1.03.06.2.01.0012'] ?? null,
                'agency_id' => $pupr->id,
                'name' => 'Normalisasi Drainase Primer Kawasan Padang Utara & Khatib Sulaiman',
                'budget_ceiling' => 18_500_000_000,
                'budget_realized' => 15_725_000_000,
                'financial_pct' => 85.0,
                'physical_pct' => 82.0,
                'verified_physical_pct' => 54.0, // Intentional financial-vs-physical gap!
                'planned_pct' => 85.0,
                'verification_status' => 'mismatch',
            ]
        );
        $subPompaBanjir = SubActivity::query()->updateOrCreate(
            ['activity_id' => $actDrainase->id, 'code' => '1.03.06.2.01.0020'],
            [
                'sipd_nomenclature_id' => $sipdMap['1.03.06.2.01.0020'] ?? null,
                'agency_id' => $pupr->id,
                'name' => 'Optimalisasi Sistem Drainase & Pompa Pengendali Banjir Ulak Karang',
                'budget_ceiling' => 16_500_000_000,
                'budget_realized' => 14_190_000_000,
                'financial_pct' => 86.0,
                'physical_pct' => 88.0,
                'verified_physical_pct' => 88.0,
                'planned_pct' => 85.0,
                'verification_status' => 'verified_field',
            ]
        );

        $apDishub = AgencyProgram::query()->updateOrCreate(
            ['agency_id' => $dishub->id, 'fiscal_year' => 2026, 'code' => '2.15.02'],
            [
                'sipd_nomenclature_id' => $sipdMap['2.15.02'] ?? null,
                'name' => 'Program Penyelenggaraan Lalu Lintas dan Angkutan Jalan (LLAJ)',
                'budget_ceiling' => 24_000_000_000,
            ]
        );
        $actTrans = Activity::query()->updateOrCreate(
            ['agency_program_id' => $apDishub->id, 'code' => '2.15.02.2.01'],
            [
                'sipd_nomenclature_id' => $sipdMap['2.15.02.2.01'] ?? null,
                'name' => 'Optimalisasi Layanan Trans Padang & E-Parkir',
                'budget_ceiling' => 24_000_000_000,
            ]
        );
        $subTrans = SubActivity::query()->updateOrCreate(
            ['activity_id' => $actTrans->id, 'code' => '2.15.02.2.01.0001'],
            [
                'sipd_nomenclature_id' => $sipdMap['2.15.02.2.01.0001'] ?? null,
                'agency_id' => $dishub->id,
                'name' => 'Revitalisasi 28 Halte Koridor 2 & Implementasi QRIS Parkir',
                'budget_ceiling' => 14_000_000_000,
                'budget_realized' => 10_640_000_000,
                'financial_pct' => 76.0,
                'physical_pct' => 74.0,
                'verified_physical_pct' => 72.0,
                'planned_pct' => 80.0,
                'verification_status' => 'verified_doc',
            ]
        );

        $apDisdik = AgencyProgram::query()->updateOrCreate(
            ['agency_id' => $disdik->id, 'fiscal_year' => 2026, 'code' => '1.01.02'],
            [
                'sipd_nomenclature_id' => $sipdMap['1.01.02'] ?? null,
                'name' => 'Program Pengelolaan Pendidikan',
                'budget_ceiling' => 31_000_000_000,
            ]
        );
        $actSmart = Activity::query()->updateOrCreate(
            ['agency_program_id' => $apDisdik->id, 'code' => '1.01.02.2.01'],
            [
                'sipd_nomenclature_id' => $sipdMap['1.01.02.2.01'] ?? null,
                'name' => 'Pengelolaan Pendidikan Sekolah Dasar & Digitalisasi Sekolah',
                'budget_ceiling' => 31_000_000_000,
            ]
        );
        $subSmart = SubActivity::query()->updateOrCreate(
            ['activity_id' => $actSmart->id, 'code' => '1.01.02.2.01.0006'],
            [
                'sipd_nomenclature_id' => $sipdMap['1.01.02.2.01.0006'] ?? null,
                'agency_id' => $disdik->id,
                'name' => 'Pengadaan Smart Classroom di 45 SD/SMP Negeri',
                'budget_ceiling' => 22_000_000_000,
                'budget_realized' => 20_460_000_000,
                'financial_pct' => 93.0,
                'physical_pct' => 95.0,
                'verified_physical_pct' => 95.0,
                'planned_pct' => 90.0,
                'verification_status' => 'verified_field',
            ]
        );

        foreach ([$subDrainaseUtara, $subPompaBanjir, $subTrans, $subSmart] as $subItem) {
            foreach (['Q1' => 0.20, 'Q2' => 0.48, 'Q3' => 0.76, 'Q4' => 1.00] as $q => $factor) {
                SubActivityPeriodSnapshot::query()->updateOrCreate(
                    ['sub_activity_id' => $subItem->id, 'fiscal_year' => 2026, 'period' => $q],
                    [
                        'planned_pct' => round($subItem->planned_pct * $factor, 2),
                        'financial_pct' => round($subItem->financial_pct * $factor, 2),
                        'physical_pct' => round($subItem->physical_pct * $factor, 2),
                        'verified_physical_pct' => $subItem->verified_physical_pct !== null
                            ? round($subItem->verified_physical_pct * $factor, 2)
                            : null,
                        'is_locked' => $q !== 'Q4',
                    ]
                );
            }
        }

        // Public Services (M3)
        $svcKtp = PublicService::query()->updateOrCreate(
            ['agency_id' => $dukcapil->id, 'code' => 'LAY-KTP-01'],
            [
                'name' => 'Penerbitan e-KTP dan Kartu Keluarga',
                'sla_minutes' => 30,
                'avg_completion_minutes' => 48, // SLA breached!
                'monthly_volume' => 6420,
                'complaint_count' => 23,
                'satisfaction_score' => 78.5,
                'verified_sla_minutes' => 52,
                'verification_status' => 'mismatch',
            ]
        );
        PublicService::query()->updateOrCreate(
            ['agency_id' => $bapenda->id, 'code' => 'LAY-PBB-01'],
            [
                'name' => 'Pelayanan Mutasi & Pembayaran PBB-P2 Online',
                'sla_minutes' => 45,
                'avg_completion_minutes' => 28,
                'monthly_volume' => 4850,
                'complaint_count' => 4,
                'satisfaction_score' => 89.2,
                'verified_sla_minutes' => 30,
                'verification_status' => 'verified_field',
            ]
        );
        PublicService::query()->updateOrCreate(
            ['agency_id' => $pupr->id, 'code' => 'LAY-PBG-01'],
            [
                'name' => 'Persetujuan Bangunan Gedung (PBG) Terpadu',
                'sla_minutes' => 120,
                'avg_completion_minutes' => 145,
                'monthly_volume' => 310,
                'complaint_count' => 17,
                'satisfaction_score' => 74.0,
                'verified_sla_minutes' => null,
                'verification_status' => 'reported',
            ]
        );

        // e-Kinerja / SAKIP Indicators (M3)
        AgencyIndicator::query()->updateOrCreate(
            ['agency_id' => $pupr->id, 'fiscal_year' => 2026, 'code' => 'EKIN-PUPR-01'],
            [
                'sub_activity_id' => $subDrainaseUtara->id, // mismatch! triggers R-OPD-03
                'name' => 'Persentase panjang saluran drainase primer berfungsi optimal',
                'unit' => '%',
                'target_value' => 100.0,
                'realized_value' => 100.0,
                'achievement_pct' => 100.0,
                'input_channel' => 'import',
                'external_ref' => 'SAKIP-2026-PUPR-01',
            ]
        );
        AgencyIndicator::query()->updateOrCreate(
            ['agency_id' => $pupr->id, 'fiscal_year' => 2026, 'code' => 'EKIN-PUPR-02'],
            [
                'sub_activity_id' => $subPompaBanjir->id,
                'name' => 'Persentase kesiapan operasional pompa pengendali banjir',
                'unit' => '%',
                'target_value' => 100.0,
                'realized_value' => 92.0,
                'achievement_pct' => 92.0,
                'input_channel' => 'import',
                'external_ref' => 'SAKIP-2026-PUPR-02',
            ]
        );
        AgencyIndicator::query()->updateOrCreate(
            ['agency_id' => $dishub->id, 'fiscal_year' => 2026, 'code' => 'EKIN-DISHUB-01'],
            [
                'sub_activity_id' => $subTrans->id,
                'name' => 'Cakupan halte Trans Padang memenuhi standar pelayanan',
                'unit' => 'Halte',
                'target_value' => 28.0,
                'realized_value' => 22.0,
                'achievement_pct' => 78.57,
                'input_channel' => 'import',
                'external_ref' => 'SAKIP-2026-DISHUB-01',
            ]
        );
        AgencyIndicator::query()->updateOrCreate(
            ['agency_id' => $disdik->id, 'fiscal_year' => 2026, 'code' => 'EKIN-DISDIK-01'],
            [
                'sub_activity_id' => $subSmart->id,
                'name' => 'Persentase sekolah negeri terdigitalisasi Smart Classroom',
                'unit' => 'Sekolah',
                'target_value' => 45.0,
                'realized_value' => 43.0,
                'achievement_pct' => 95.56,
                'input_channel' => 'import',
                'external_ref' => 'SAKIP-2026-DISDIK-01',
            ]
        );

        // 8. Flagship Programs (M2: Monitoring Progul — 9 Progul Resmi & 40 Aktivasi Kota Padang 2025-2029)
        $this->call(FlagshipProgramSeeder::class);

        $activationsByCode = ProgramActivation::query()->pluck('id', 'code');

        FlagshipProgram::query()->whereNull('activated_at')->update([
            'activated_at' => '2026-01-20 09:00:00',
            'activated_by' => $waliKota->id,
        ]);

        $progulBanjir = FlagshipProgram::query()->where('code', 'PG-06')->firstOrFail();
        $progulBanjir->update([
            'lead_agency_id' => $pupr->id,
            'pic_position_id' => $posKadisPupr->id,
            'budget_ceiling' => 49_000_000_000,
            'activated_at' => '2026-01-20 09:00:00',
            'activated_by' => $waliKota->id,
            'activation_note' => 'Prioritas utama penanganan genangan musim hujan & transportasi kota.',
            'is_public_published' => true,
        ]);
        $progulBanjir->policies()->sync([$perwakoBanjir->id, $skTransPadang->id]);
        $progulBanjir->agencies()->syncWithoutDetaching([
            $pupr->id => ['role' => 'lead'],
            $dishub->id => ['role' => 'supporting'],
        ]);

        $planBanjir1 = ActionPlan::query()->updateOrCreate(
            ['flagship_program_id' => $progulBanjir->id, 'title' => 'Normalisasi Drainase Primer Khatib Sulaiman (4,5 km)'],
            [
                'program_activation_id' => $activationsByCode['PG-06.02'] ?? null,
                'agency_id' => $pupr->id,
                'pic_position_id' => $posKabidDrainase->id,
                'sub_activity_id' => $subDrainaseUtara->id,
                'is_physical' => true,
                'location_name' => 'Jl. Khatib Sulaiman, Padang Utara',
                'latitude' => -0.9244000,
                'longitude' => 100.3622000,
                'weight_pct' => 35.0,
                'start_date' => '2026-02-01',
                'due_date' => '2026-11-30',
                'reported_progress_pct' => 92.0,
                'verified_progress_pct' => 54.0, // Big Claim vs Fact gap!
                'status' => 'delayed',
                'verification_status' => 'mismatch',
                'last_reported_at' => now()->subDays(2),
            ]
        );

        $planBanjir2 = ActionPlan::query()->updateOrCreate(
            ['flagship_program_id' => $progulBanjir->id, 'title' => 'Pemasangan 2 Unit Rumah Pompa Banjir Ulak Karang'],
            [
                'program_activation_id' => $activationsByCode['PG-06.02'] ?? null,
                'agency_id' => $pupr->id,
                'pic_position_id' => $posKabidDrainase->id,
                'sub_activity_id' => $subPompaBanjir->id,
                'is_physical' => true,
                'location_name' => 'Ulak Karang Selatan, Padang Utara',
                'latitude' => -0.9102000,
                'longitude' => 100.3515000,
                'weight_pct' => 25.0,
                'start_date' => '2026-03-01',
                'due_date' => '2026-12-20',
                'reported_progress_pct' => 88.0,
                'verified_progress_pct' => 88.0,
                'status' => 'in_progress',
                'verification_status' => 'verified_field',
                'last_reported_at' => now()->subDays(1),
            ]
        );

        // Indicators for Progul Padang Rancak / Pengendalian Banjir (Output, Impact/IKM)
        $indBanjirOut = ProgramIndicator::query()->updateOrCreate(
            ['flagship_program_id' => $progulBanjir->id, 'code' => 'IND-BNJ-OUT1'],
            [
                'level' => 'output',
                'name' => 'Panjang saluran drainase primer ternormalisasi',
                'operational_definition' => 'Total kilometer saluran primer yang tuntas pengerukan dan betonisasi sesuai spesifikasi.',
                'unit' => 'km',
                'direction' => 'higher_better',
                'aggregation_method' => 'cumulative',
            ]
        );
        $tgtBanjirQ4 = IndicatorTarget::query()->updateOrCreate(
            ['program_indicator_id' => $indBanjirOut->id, 'fiscal_year' => 2026, 'version' => 1, 'period' => 'Q4'],
            ['target_value' => 12.0, 'is_locked' => true, 'approved_by' => $adminBappeda->id, 'approved_at' => '2026-01-20']
        );
        $recAch = app(RecordIndicatorAchievementAction::class);
        $achBanjirOut = $recAch->handle($indBanjirOut, $tgtBanjirQ4, 10.8, $opPupr, null, 'Laporan fisik Q4 dari kontraktor', 'approved_opd');
        $achBanjirOut->update(['verified_value' => 7.4, 'verified_performance_pct' => 61.67, 'approval_status' => 'mismatch']);

        $indBanjirImp = ProgramIndicator::query()->updateOrCreate(
            ['flagship_program_id' => $progulBanjir->id, 'code' => 'IND-BNJ-IMP1'],
            [
                'level' => 'impact',
                'name' => 'Indeks Kepuasan Masyarakat (IKM) Penanganan Banjir',
                'operational_definition' => 'Skor IKM dari survei eksternal independen di 6 kecamatan rawan genangan.',
                'unit' => 'skor (0-100)',
                'direction' => 'higher_better',
                'aggregation_method' => 'last',
            ]
        );
        $tgtBanjirImp = IndicatorTarget::query()->updateOrCreate(
            ['program_indicator_id' => $indBanjirImp->id, 'fiscal_year' => 2026, 'version' => 1, 'period' => 'ANNUAL'],
            ['target_value' => 82.0, 'is_locked' => true, 'approved_by' => $adminBappeda->id, 'approved_at' => '2026-01-20']
        );
        $recAch->handle(
            $indBanjirImp,
            $tgtBanjirImp,
            74.5,
            $adminBappeda,
            [
                'survey_name' => 'Survei IKM Infrastruktur Kota Padang 2026',
                'institution' => 'LPPM Universitas Andalas',
                'sample_size' => 1200,
                'survey_date' => '2026-11-25',
            ],
            'Warga Padang Utara masih mengeluhkan genangan di simpang Khatib Sulaiman.',
            'verified_doc'
        );

        // Progul PG-02: Padang Juara (Verified!)
        $progulSmart = FlagshipProgram::query()->where('code', 'PG-02')->firstOrFail();
        $progulSmart->update([
            'lead_agency_id' => $disdik->id,
            'pic_position_id' => $posKadisDisdik->id,
            'budget_ceiling' => 22_000_000_000,
            'activated_at' => '2026-01-22 10:00:00',
            'activated_by' => $waliKota->id,
            'is_public_published' => true,
        ]);
        $progulSmart->policies()->sync([$juknisSmart->id]);

        $planSmart1 = ActionPlan::query()->updateOrCreate(
            ['flagship_program_id' => $progulSmart->id, 'title' => 'Instalasi Smart Classroom di 45 SD/SMP Negeri'],
            [
                'program_activation_id' => $activationsByCode['PG-02.01'] ?? null,
                'agency_id' => $disdik->id,
                'pic_position_id' => $posKadisDisdik->id,
                'sub_activity_id' => $subSmart->id,
                'is_physical' => true,
                'location_name' => '45 Sekolah Negeri Kota Padang',
                'latitude' => -0.9478000,
                'longitude' => 100.3694000,
                'weight_pct' => 60.0,
                'start_date' => '2026-02-10',
                'due_date' => '2026-12-10',
                'reported_progress_pct' => 96.0,
                'verified_progress_pct' => 95.0,
                'status' => 'in_progress',
                'verification_status' => 'verified_field',
                'last_reported_at' => now()->subDays(1),
            ]
        );
        ActionPlan::query()->updateOrCreate(
            ['flagship_program_id' => $progulSmart->id, 'title' => 'Penyaluran LKS & Seragam Sekolah Gratis 3.500 Siswa'],
            [
                'program_activation_id' => $activationsByCode['PG-02.02'] ?? null,
                'agency_id' => $disdik->id,
                'pic_position_id' => $posKadisDisdik->id,
                'is_physical' => false,
                'location_name' => 'Dinas Pendidikan Kota Padang',
                'weight_pct' => 40.0,
                'start_date' => '2026-03-01',
                'due_date' => '2026-12-15',
                'reported_progress_pct' => 100.0,
                'verified_progress_pct' => 100.0,
                'status' => 'completed',
                'verification_status' => 'verified_field',
                'last_reported_at' => now()->subDays(3),
            ]
        );

        // Aktivasi PG-06.06 (Transportasi Publik & Pemberhentian Ramah Warga) under PG-06
        $progulTrans = $progulBanjir;
        ActionPlan::query()->updateOrCreate(
            ['flagship_program_id' => $progulBanjir->id, 'title' => 'Revitalisasi 28 Halte Koridor 2 Trans Padang'],
            [
                'program_activation_id' => $activationsByCode['PG-06.06'] ?? null,
                'agency_id' => $dishub->id,
                'pic_position_id' => $posKadisDishub->id,
                'sub_activity_id' => $subTrans->id,
                'is_physical' => true,
                'location_name' => 'Koridor Jl. Sudirman - Pasar Raya',
                'latitude' => -0.9502000,
                'longitude' => 100.3601000,
                'weight_pct' => 25.0,
                'start_date' => '2026-03-01',
                'due_date' => '2026-12-20',
                'reported_progress_pct' => 78.0,
                'verified_progress_pct' => 70.0,
                'status' => 'in_progress',
                'verification_status' => 'verified_doc',
                'last_reported_at' => now()->subDays(4),
            ]
        );
        ActionPlan::query()->updateOrCreate(
            ['flagship_program_id' => $progulBanjir->id, 'title' => 'Aktivasi Pembayaran QRIS pada 120 Kantong Parkir'],
            [
                'program_activation_id' => $activationsByCode['PG-06.06'] ?? null,
                'agency_id' => $dishub->id,
                'pic_position_id' => $posKadisDishub->id,
                'is_physical' => true,
                'location_name' => 'Kawasan Pantai Padang & Pasar Raya',
                'latitude' => -0.9537000,
                'longitude' => 100.3544000,
                'weight_pct' => 15.0,
                'start_date' => '2026-04-01',
                'due_date' => '2026-12-25',
                'reported_progress_pct' => 72.0,
                'verified_progress_pct' => 58.0,
                'status' => 'in_progress',
                'verification_status' => 'needs_clarification',
                'last_reported_at' => now()->subDays(6),
            ]
        );

        // Progul PG-01: Active WITHOUT policy (triggers R-POL-01!) & unpublished for public API test
        $progulUmkm = FlagshipProgram::query()->where('code', 'PG-01')->firstOrFail();
        $progulUmkm->update([
            'budget_ceiling' => 8_500_000_000,
            'activated_at' => '2026-02-15 09:00:00',
            'activated_by' => $adminBappeda->id,
            'is_public_published' => false,
        ]);
        ActionPlan::query()->updateOrCreate(
            ['flagship_program_id' => $progulUmkm->id, 'title' => 'Pemasangan 250 Unit Tapping Box Pajak Restoran & Hotel'],
            [
                'program_activation_id' => $activationsByCode['PG-01.04'] ?? null,
                'agency_id' => $bapenda->id,
                'pic_position_id' => $posKabanBapenda->id,
                'is_physical' => true,
                'location_name' => 'Kecamatan Padang Barat & Padang Selatan',
                'latitude' => -0.9559000,
                'longitude' => 100.3618000,
                'weight_pct' => 100.0,
                'start_date' => '2026-03-01',
                'due_date' => '2026-12-20',
                'reported_progress_pct' => 84.0,
                'verified_progress_pct' => 80.0,
                'status' => 'in_progress',
                'verification_status' => 'verified_doc',
                'last_reported_at' => now()->subDays(2),
            ]
        );

        // Seed multi-Sub Kegiatan & Sumber Dana pivot for ActionPlans
        $fundingSourcesBySubId = [
            $subDrainaseUtara->id => 'APBD Murni',
            $subPompaBanjir->id => 'DAK Fisik',
            $subSmart->id => 'DAU',
            $subTrans->id => 'APBD Murni',
        ];
        ActionPlan::query()->whereNotNull('sub_activity_id')->with('subActivity:id,budget_ceiling')->get()->each(
            static function (ActionPlan $ap) use ($fundingSourcesBySubId): void {
                if ($ap->sub_activity_id === null) {
                    return;
                }
                $ap->subActivities()->syncWithoutDetaching([
                    $ap->sub_activity_id => [
                        'funding_source' => $fundingSourcesBySubId[$ap->sub_activity_id] ?? 'APBD Murni',
                        'allocated_budget' => $ap->subActivity?->budget_ceiling,
                        'notes' => 'Sumber dana utama Sub Kegiatan SIPD',
                    ],
                ]);
            }
        );

        // 9. Sample Evidences & Auto Checks (M6)
        $ev1 = Evidence::query()->updateOrCreate(
            ['evidenceable_type' => 'action_plan', 'evidenceable_id' => $planBanjir1->id, 'title' => 'Foto Progres Pengerukan Segmen 2 Khatib Sulaiman'],
            [
                'category' => 'progress',
                'description' => 'Dokumentasi pengerukan saluran primer segmen 2.',
                'sha256_hash' => hash('sha256', 'sample-drainase-segmen-2'),
                'latitude' => -0.9289000, // ~550m away from plan location!
                'longitude' => 100.3658000,
                'captured_at' => now()->subDays(5),
                'verification_status' => 'needs_clarification',
                'uploaded_by' => $opPupr->id,
            ]
        );
        EvidenceCheck::query()->updateOrCreate(
            ['evidence_id' => $ev1->id, 'check_type' => 'geotag'],
            ['passed' => false, 'severity' => 'warning', 'detail' => ['distance_meters' => 641.2, 'max_radius_meters' => 300, 'message' => 'Koordinat foto berada 641 m dari titik rencana aksi (batas 300 m).']]
        );
        EvidenceCheck::query()->updateOrCreate(
            ['evidence_id' => $ev1->id, 'check_type' => 'duplicate'],
            ['passed' => true, 'severity' => 'info', 'detail' => ['message' => 'Tidak ditemukan duplikasi file.']]
        );

        $ev2 = Evidence::query()->updateOrCreate(
            ['evidenceable_type' => 'action_plan', 'evidenceable_id' => $planSmart1->id, 'title' => 'BAST & Foto Instalasi Smart Board SMPN 1 Padang'],
            [
                'category' => 'after',
                'description' => 'Berita Acara Serah Terima dan dokumentasi ruang kelas pintar.',
                'sha256_hash' => hash('sha256', 'sample-smart-school-smpn1'),
                'latitude' => -0.9479000,
                'longitude' => 100.3693000,
                'captured_at' => now()->subDays(3),
                'verification_status' => 'valid',
                'uploaded_by' => $adminBappeda->id,
                'reviewed_by' => $timKhusus->id,
                'reviewed_at' => now()->subDays(1),
                'review_note' => 'Dokumen BAST dan foto geotag sesuai lokasi.',
            ]
        );
        EvidenceCheck::query()->updateOrCreate(
            ['evidence_id' => $ev2->id, 'check_type' => 'geotag'],
            ['passed' => true, 'severity' => 'info', 'detail' => ['distance_meters' => 15.6, 'max_radius_meters' => 300, 'message' => 'Koordinat foto berada dalam radius toleransi.']]
        );

        // Recalculate all Progul metrics
        $recalc = app(RecalculateProgramMetricsAction::class);
        foreach (FlagshipProgram::query()->get() as $p) {
            $recalc->handle($p);
        }

        // 10. Verification Cycle Q4 2026 & Field Visits (M6)
        $cycleQ4 = VerificationCycle::query()->updateOrCreate(
            ['fiscal_year' => 2026, 'period' => 'Q4'],
            [
                'input_deadline' => '2026-12-20',
                'desk_review_deadline' => '2026-12-26',
                'field_visit_deadline' => '2027-01-10',
                'quota_progul' => 8,
                'quota_opd_activity' => 5,
                'quota_public_service' => 4,
                'risk_ratio_pct' => 70,
                'status' => 'field_visit',
            ]
        );

        FieldVisit::query()->updateOrCreate(
            ['verification_cycle_id' => $cycleQ4->id, 'target_type' => 'action_plan', 'target_id' => $planBanjir1->id],
            [
                'visit_mode' => 'quarterly',
                'verifier_user_id' => $timKhusus->id,
                'selection_reason' => 'risk',
                'risk_score' => 88.5,
                'scheduled_date' => '2026-12-14',
                'visited_at' => now()->subDays(2),
                'checkin_latitude' => -0.9245000,
                'checkin_longitude' => 100.3621000,
                'geofence_valid' => true,
                'checklist_result' => ['fisik_terpasang' => false, 'panjang_terukur_km' => 2.4, 'catatan_warga' => 'Saluran di segmen 3 masih tersumbat sedimen'],
                'result' => 'tidak_sesuai',
                'verified_value' => 54.0,
                'notes' => 'OPD mengklaim 92%, namun hasil ukur lapangan baru mencapai 54% (segmen 3 belum dikerjakan).',
            ]
        );

        FieldVisit::query()->updateOrCreate(
            ['verification_cycle_id' => $cycleQ4->id, 'target_type' => 'public_service', 'target_id' => $svcKtp->id],
            [
                'visit_mode' => 'dynamic',
                'verifier_user_id' => $timKhusus->id,
                'requested_by' => $waliKota->id,
                'selection_reason' => 'executive_request',
                'risk_score' => 81.0,
                'scheduled_date' => '2026-12-15',
                'visited_at' => now()->subDay(),
                'checkin_latitude' => -0.9462000,
                'checkin_longitude' => 100.3651000,
                'geofence_valid' => true,
                'checklist_result' => ['uji_petik_antrean_menit' => 52, 'sla_target_menit' => 30, 'petugas_loket_aktif' => 4],
                'result' => 'tidak_sesuai',
                'verified_value' => 52.0,
                'notes' => 'Uji petik loket menunjukkan rata-rata waktu tunggu 52 menit (melampaui SLA 30 menit).',
            ]
        );

        // 11. GIS / Peta Strategis Features (M4 — 7 layers, Kota Padang coordinates & PostGIS Polygons)
        $geoRows = [
            ['potensi_pad', 'PAD-PB', 'Zona Komersial Padang Barat', 'Padang Barat', -0.9522, 100.3592, ['potential_idr' => 48_000_000_000, 'realized_idr' => 39_500_000_000, 'gap_pct' => 17.7], null],
            ['potensi_pad', 'PAD-PU', 'Koridor Bisnis Khatib Sulaiman', 'Padang Utara', -0.9231, 100.3629, ['potential_idr' => 36_000_000_000, 'realized_idr' => 24_200_000_000, 'gap_pct' => 32.8], null],
            ['potensi_pad', 'PAD-PS', 'Kawasan Wisata Pantai & Pondok', 'Padang Selatan', -0.9612, 100.3614, ['potential_idr' => 29_000_000_000, 'realized_idr' => 21_800_000_000, 'gap_pct' => 24.8], null],
            ['potensi_pad', 'PAD-PT', 'Koridor Niaga Padang Timur & Andalas', 'Padang Timur', -0.9410, 100.3760, ['potential_idr' => 22_000_000_000, 'realized_idr' => 16_900_000_000, 'gap_pct' => 23.2], null],
            ['kantong_parkir', 'PKR-01', 'Kantong Parkir Pantai Padang (Taplau)', 'Padang Barat', -0.9541, 100.3522, ['capacity_slots' => 240, 'estimated_monthly_idr' => 95_000_000, 'realized_monthly_idr' => 54_000_000, 'qris_active' => true], null],
            ['kantong_parkir', 'PKR-02', 'Kantong Parkir Pasar Raya Blok A', 'Padang Barat', -0.9498, 100.3612, ['capacity_slots' => 320, 'estimated_monthly_idr' => 130_000_000, 'realized_monthly_idr' => 108_000_000, 'qris_active' => true], null],
            ['kantong_parkir', 'PKR-03', 'Kantong Parkir Kawasan GOR H. Agus Salim', 'Padang Barat', -0.9315, 100.3588, ['capacity_slots' => 180, 'estimated_monthly_idr' => 65_000_000, 'realized_monthly_idr' => 41_000_000, 'qris_active' => false], null],
            ['aset_tanah', 'AST-01', 'Lahan Eks Terminal Lintas Andalas', 'Padang Barat', -0.9465, 100.3585, ['area_m2' => 14200, 'certificate_status' => 'SHP Aktif', 'utilization' => 'RTH & Komersial'], null],
            ['aset_tanah', 'AST-02', 'Aset Pemko Kawasan Balai Kota Air Pacah', 'Padang Utara', -0.8995, 100.3562, ['area_m2' => 28500, 'certificate_status' => 'SHP Aktif', 'utilization' => 'Perkantoran'], null],
            ['objek_pajak', 'PJK-01', 'Klaster Hotel & Restoran Jl. Sudirman', 'Padang Barat', -0.9482, 100.3608, ['taxpayer_count' => 84, 'compliance_pct' => 88.5], null],
            ['objek_pajak', 'PJK-02', 'Klaster Kuliner & Kafe Pondok', 'Padang Selatan', -0.9605, 100.3620, ['taxpayer_count' => 62, 'compliance_pct' => 79.0], null],
            ['zona_nilai_tanah', 'ZNT-01', 'Zona Nilai Tanah Premium Jl. Jend. Sudirman', 'Padang Barat', -0.9471, 100.3605, ['avg_value_per_m2' => 18_500_000, 'njop_ratio' => 0.54], null],
            ['zona_nilai_tanah', 'ZNT-02', 'Zona Nilai Tanah Khatib Sulaiman', 'Padang Utara', -0.9255, 100.3620, ['avg_value_per_m2' => 14_200_000, 'njop_ratio' => 0.61], null],
            ['potensi_bencana', 'BNC-01', 'Zona Rawan Genangan & Abrasi Ulak Karang', 'Padang Utara', -0.9108, 100.3510, ['hazard_type' => 'Banjir & Abrasi', 'risk_level' => 'Tinggi'], 'POLYGON((100.3470 -0.9070, 100.3560 -0.9070, 100.3560 -0.9160, 100.3470 -0.9160, 100.3470 -0.9070))'],
            ['potensi_bencana', 'BNC-02', 'Zona Abrasi & Tsunami Pantai Padang', 'Padang Barat', -0.9535, 100.3515, ['hazard_type' => 'Abrasi & Gelombang Pasang', 'risk_level' => 'Tinggi'], 'POLYGON((100.3490 -0.9470, 100.3545 -0.9470, 100.3545 -0.9610, 100.3490 -0.9610, 100.3490 -0.9470))'],
            ['batas_wilayah', 'WIL-11', 'Kecamatan Padang Utara', 'Padang Utara', -0.9180, 100.3580, ['population' => 71200, 'kelurahan_count' => 7], 'POLYGON((100.3480 -0.9020, 100.3690 -0.9020, 100.3690 -0.9330, 100.3480 -0.9330, 100.3480 -0.9020))'],
            ['batas_wilayah', 'WIL-12', 'Kecamatan Padang Barat', 'Padang Barat', -0.9480, 100.3580, ['population' => 54800, 'kelurahan_count' => 10], 'POLYGON((100.3495 -0.9335, 100.3665 -0.9335, 100.3665 -0.9585, 100.3495 -0.9585, 100.3495 -0.9335))'],
            ['batas_wilayah', 'WIL-13', 'Kecamatan Padang Selatan', 'Padang Selatan', -0.9640, 100.3640, ['population' => 62100, 'kelurahan_count' => 12], 'POLYGON((100.3510 -0.9590, 100.3760 -0.9590, 100.3760 -0.9740, 100.3510 -0.9740, 100.3510 -0.9590))'],
            ['batas_wilayah', 'WIL-14', 'Kecamatan Padang Timur', 'Padang Timur', -0.9430, 100.3760, ['population' => 81400, 'kelurahan_count' => 10], 'POLYGON((100.3670 -0.9335, 100.3880 -0.9335, 100.3880 -0.9585, 100.3670 -0.9585, 100.3670 -0.9335))'],
        ];

        foreach ($geoRows as [$layer, $code, $name, $district, $lat, $lng, $props, $wktPolygon]) {
            $feature = GeoFeature::query()->updateOrCreate(
                ['layer' => $layer, 'code' => $code],
                [
                    'name' => $name,
                    'district' => $district,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'properties' => $props,
                    'data_updated_at' => now()->subDays(3),
                    'input_channel' => 'import',
                ]
            );
            if (DB::getDriverName() === 'pgsql') {
                if ($wktPolygon !== null) {
                    DB::statement(
                        'UPDATE geo_features SET geometry = ST_GeomFromText(?, 4326) WHERE id = ?',
                        [$wktPolygon, $feature->id]
                    );
                } else {
                    DB::statement(
                        'UPDATE geo_features SET geometry = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                        [$lng, $lat, $feature->id]
                    );
                }
            }
        }

        // 12. Public Issues (M5 — 3 Channels: SP4N-LAPOR!, Media Sosial, Kanal Pengaduan OPD)
        $issues = [
            ['sp4n_lapor', 'SP4N-2026-99101', 'Genangan air setinggi 40 cm di Jl. Khatib Sulaiman setelah hujan 1 jam', 'Drainase yang dilaporkan sudah dikeruk ternyata masih meluap di depan simpang Masjid Raya.', 'Infrastruktur & Banjir', 'negative', $pupr->id, $progulBanjir->id, null, 'Padang Utara', -0.9242, 100.3624, 'open', now()->subDays(7), now()->subDays(2)],
            ['social_media', 'IG-2026-88412', 'Antrean cetak e-KTP di Dukcapil membludak sampai 1 jam lebih', 'Laporan warga di Instagram resmi Pemko terkait waktu tunggu loket e-KTP.', 'Layanan Kependudukan', 'negative', $dukcapil->id, null, $svcKtp->id, 'Padang Barat', -0.9462, 100.3651, 'in_progress', now()->subDays(3), now()->addDays(2)],
            ['opd_channel', 'WA-DISHUB-2026-441', 'Juru parkir di Pantai Padang tidak menyediakan QRIS & tarif tidak sesuai', 'Aduan langsung ke kanal WhatsApp resmi Dishub Kota Padang.', 'Parkir & Retribusi', 'negative', $dishub->id, $progulTrans->id, null, 'Padang Barat', -0.9540, 100.3525, 'open', now()->subDays(4), now()->subDay()],
            ['sp4n_lapor', 'SP4N-2026-99210', 'Apresiasi ruang kelas pintar SMPN 1 Padang sangat membantu pembelajaran', 'Orang tua murid mengapresiasi program Padang Smart School.', 'Pendidikan', 'positive', $disdik->id, $progulSmart->id, null, 'Padang Barat', -0.9478, 100.3694, 'resolved', now()->subDays(10), now()->subDays(5)],
            ['opd_channel', 'WEB-PUPR-2026-119', 'Lampu penerangan jalan mati di sekitar halte Trans Padang koridor 2', 'Aduan warga melalui portal pengaduan Dinas PUPR.', 'Fasilitas Umum', 'negative', $pupr->id, $progulTrans->id, null, 'Padang Timur', -0.9421, 100.3712, 'reopened', now()->subDays(12), now()->subDays(6)],
        ];

        foreach ($issues as [$src, $ext, $title, $desc, $cat, $sent, $agId, $progId, $svcId, $dist, $lat, $lng, $status, $repAt, $slaDue]) {
            PublicIssue::query()->updateOrCreate(
                ['source' => $src, 'external_ref' => $ext],
                [
                    'title' => $title,
                    'description' => $desc,
                    'category' => $cat,
                    'sentiment' => $sent,
                    'agency_id' => $agId,
                    'flagship_program_id' => $progId,
                    'public_service_id' => $svcId,
                    'district' => $dist,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'status' => $status,
                    'reported_at' => $repAt,
                    'sla_due_at' => $slaDue,
                    'input_channel' => 'import',
                ]
            );
        }

        // 13. Data Sources Registry (§3.2 — Hybrid Ingest)
        $sources = [
            ['sipd', 'SIPD / SIPD-RI (Anggaran & Realisasi)', 'agency_performance', 'import', 720, now()->subDays(2)],
            ['ekinerja', 'e-Kinerja / SAKIP OPD', 'agency_performance', 'import', 2160, now()->subDays(12)],
            ['sp4n_lapor', 'SP4N-LAPOR! Nasional', 'issue', 'import', 168, now()->subHours(6)],
            ['medsos_opd', 'Media Sosial & Kanal Pengaduan OPD', 'issue', 'import', 48, now()->subHours(18)],
            ['jdih', 'JDIH Kota Padang (Perwako, SK, Juknis)', 'policy', 'manual', 720, now()->subDays(5)],
            ['bpkad_aset', 'SIMDA BMD / Sebaran Aset Tanah (BPKAD)', 'gis', 'import', 720, now()->subDays(10)],
            ['bapenda_pad', 'Bapenda (Objek Pajak & Potensi PAD)', 'gis', 'import', 720, now()->subDays(4)],
            ['dishub_parkir', 'Dishub (Kantong Parkir & Retribusi)', 'gis', 'import', 168, now()->subDays(9)], // Deliberately stale for R-DAT-01!
            ['bpbd_bencana', 'BPBD / inaRISK Kawasan Rawan Bencana', 'gis', 'import', 720, now()->subDays(14)],
            ['simpeg', 'SIMPEG Pemetaan Jabatan & Pejabat', 'organization', 'import', 720, now()->subDays(8)],
        ];

        foreach ($sources as [$code, $name, $module, $channel, $slaHours, $lastSync]) {
            DataSource::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'module' => $module,
                    'active_channel' => $channel,
                    'freshness_sla_hours' => $slaHours,
                    'last_synced_at' => $lastSync,
                    'is_active' => true,
                ]
            );
        }

        // 13b. Seed 104 Kelurahan / 11 Kecamatan Kota Padang official boundaries
        $this->call(PadangBoundaryGeoJsonSeeder::class);

        // 14. Run Rule Engine to populate real findings!
        app(EvaluateRulesAction::class)->handle();
    }
}
