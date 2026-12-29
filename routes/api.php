<?php

declare(strict_types=1);

use App\Http\Controllers\Api\PublicV1\PublicProgulController;
use App\Http\Controllers\Api\V1\AgencyPerformanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\FlagshipProgramController;
use App\Http\Controllers\Api\V1\GeospatialController;
use App\Http\Controllers\Api\V1\IngestController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PolicyController;
use App\Http\Controllers\Api\V1\PublicIssueController;
use App\Http\Controllers\Api\V1\RoleManagementController;
use App\Http\Controllers\Api\V1\RuleEngineController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Middleware\VerifyPublicApiKey;
use Illuminate\Support\Facades\Route;

// Public Read-Only API for padang.go.id (M10)
Route::prefix('public/v1')
    ->middleware([VerifyPublicApiKey::class, 'throttle:60,1'])
    ->group(function (): void {
        Route::get('/summary', [PublicProgulController::class, 'summary']);
        Route::get('/progul', [PublicProgulController::class, 'index']);
        Route::get('/progul/{code}', [PublicProgulController::class, 'show']);
    });

// Internal Executive & Operational API (v1)
Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:20,1');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::patch('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::patch('/auth/password', [AuthController::class, 'updatePassword']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // M8: Executive Dashboard
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

        // M2: Monitoring Progul (Input Manual Lengkap)
        Route::get('/progul', [FlagshipProgramController::class, 'index']);
        Route::post('/progul', [FlagshipProgramController::class, 'store']);
        Route::get('/progul/{program}', [FlagshipProgramController::class, 'show']);
        Route::post('/progul/{program}/activation', [FlagshipProgramController::class, 'activate']);
        Route::patch('/progul/{program}/agencies', [FlagshipProgramController::class, 'syncProgramAgencies']);
        Route::post('/progul/{program}/activations', [FlagshipProgramController::class, 'storeActivation']);
        Route::patch('/activations/{activation}/agencies', [FlagshipProgramController::class, 'syncActivationAgencies']);
        Route::patch('/progul/{program}/public-publish', [FlagshipProgramController::class, 'togglePublicPublish']);
        Route::post('/progul/{program}/action-plans', [FlagshipProgramController::class, 'storeActionPlan']);
        Route::patch('/action-plans/{actionPlan}', [FlagshipProgramController::class, 'updateActionPlan']);
        Route::put('/action-plans/{actionPlan}/sub-activities', [FlagshipProgramController::class, 'syncActionPlanSubActivities']);
        Route::patch('/action-plans/{actionPlan}/progress', [FlagshipProgramController::class, 'updateActionPlanProgress']);
        Route::post('/progul/{program}/indicators', [FlagshipProgramController::class, 'storeIndicator']);
        Route::post('/indicators/{indicator}/targets/revise', [FlagshipProgramController::class, 'reviseTarget']);
        Route::post('/indicators/{indicator}/achievements', [FlagshipProgramController::class, 'recordAchievement']);
        Route::post('/achievements/{achievement}/approve-opd', [FlagshipProgramController::class, 'approveAchievementOpd']);
        Route::post('/achievements/{achievement}/transition', [FlagshipProgramController::class, 'transitionAchievement']);

        // M6: Verifikasi Lapangan (Tim Khusus + Spatie MediaLibrary Evidences)
        Route::get('/verification/evidences', [VerificationController::class, 'evidences']);
        Route::post('/evidences', [VerificationController::class, 'uploadEvidence']);
        Route::patch('/evidences/{evidence}/review', [VerificationController::class, 'reviewEvidence']);
        Route::get('/verification/cycles', [VerificationController::class, 'cycles']);
        Route::post('/verification/cycles/{cycle}/sample', [VerificationController::class, 'generateSampling']);
        Route::get('/verification/visits', [VerificationController::class, 'visits']);
        Route::post('/verification/visits/dynamic', [VerificationController::class, 'requestDynamicVisit']);
        Route::post('/verification/visits/{visit}/complete', [VerificationController::class, 'completeVisit']);

        // M3: Kinerja OPD & Nomenklatur SIPD
        Route::get('/agency-performance', [AgencyPerformanceController::class, 'index']);
        Route::get('/sipd-nomenclatures', [AgencyPerformanceController::class, 'nomenclatures']);
        Route::patch('/sipd-nomenclatures/{nomenclature}/status', [AgencyPerformanceController::class, 'updateNomenclatureStatus']);
        Route::post('/agency-performance/sub-activities', [AgencyPerformanceController::class, 'storeSubActivity']);
        Route::patch('/agency-performance/sub-activities/{subActivity}', [AgencyPerformanceController::class, 'updateSubActivity']);
        Route::patch('/agency-performance/services/{publicService}', [AgencyPerformanceController::class, 'updatePublicService']);
        Route::patch('/agency-performance/indicators/{agencyIndicator}', [AgencyPerformanceController::class, 'updateIndicator']);

        // M4: GIS / Peta Strategis & Kebencanaan
        Route::get('/gis/features', [GeospatialController::class, 'index']);
        Route::get('/gis/kebencanaan', [GeospatialController::class, 'kebencanaan']);
        Route::post('/gis/import-geojson', [GeospatialController::class, 'importGeoJson']);

        // M5: Isu & Pengaduan Masyarakat (3 Kanal)
        Route::get('/issues', [PublicIssueController::class, 'index']);
        Route::post('/issues', [PublicIssueController::class, 'store']);
        Route::patch('/issues/{issue}', [PublicIssueController::class, 'update']);

        // M1: Arahan & Kebijakan Wali Kota
        Route::get('/policies', [PolicyController::class, 'index']);
        Route::post('/policies', [PolicyController::class, 'store']);
        Route::patch('/policies/{policy}', [PolicyController::class, 'update']);

        // M7: Organisasi & Pemetaan Jabatan
        Route::get('/organization', [OrganizationController::class, 'index']);
        Route::post('/organization/positions', [OrganizationController::class, 'storePosition']);
        Route::post('/organization/positions/{position}/assign-official', [OrganizationController::class, 'assignOfficial']);

        // M9: Rule Engine & Findings
        Route::get('/rules', [RuleEngineController::class, 'rules']);
        Route::patch('/rules/{rule}', [RuleEngineController::class, 'updateRule']);
        Route::post('/rules/evaluate', [RuleEngineController::class, 'evaluate']);
        Route::get('/findings', [RuleEngineController::class, 'findings']);
        Route::post('/findings/{finding}/responses', [RuleEngineController::class, 'respondFinding']);
        Route::get('/settings/confidence-weights', [RuleEngineController::class, 'confidenceWeights']);
        Route::patch('/settings/confidence-weights', [RuleEngineController::class, 'updateConfidenceWeights']);

        // M0: Hybrid Ingest & Audit Log
        Route::get('/ingest/sources', [IngestController::class, 'sources']);
        Route::patch('/ingest/sources/{source}', [IngestController::class, 'updateSource']);
        Route::get('/ingest/sources/{source}/template', [IngestController::class, 'templateCsv']);
        Route::post('/ingest/sources/{source}/import', [IngestController::class, 'import']);
        Route::get('/ingest/quarantine', [IngestController::class, 'quarantine']);
        Route::get('/ingest/code-mappings', [IngestController::class, 'codeMappings']);
        Route::post('/ingest/code-mappings', [IngestController::class, 'storeCodeMapping']);
        Route::delete('/ingest/code-mappings/{mapping}', [IngestController::class, 'destroyCodeMapping']);
        Route::get('/audit-logs', [IngestController::class, 'auditLogs']);

        // RBAC: Manajemen Role & Pengguna
        Route::get('/roles', [RoleManagementController::class, 'index']);
        Route::post('/roles', [RoleManagementController::class, 'store']);
        Route::patch('/roles/{roleId}', [RoleManagementController::class, 'update']);
        Route::delete('/roles/{roleId}', [RoleManagementController::class, 'destroy']);
        Route::post('/users', [RoleManagementController::class, 'storeUser']);
        Route::patch('/users/{user}/role', [RoleManagementController::class, 'updateUserRole']);
    });
});
