<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\AgencyPerformance\Models\PublicService;
use App\Domains\AgencyPerformance\Models\SubActivity;
use App\Domains\FlagshipProgram\Models\ActionPlan;
use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\FlagshipProgram\Models\IndicatorAchievement;
use App\Domains\FlagshipProgram\Models\IndicatorTarget;
use App\Domains\Geospatial\Models\GeoFeature;
use App\Domains\Ingest\Models\DataSource;
use App\Domains\Organization\Models\Agency;
use App\Domains\Organization\Models\Position;
use App\Domains\Policy\Models\PolicyDocument;
use App\Domains\PublicIssue\Models\PublicIssue;
use App\Domains\RuleEngine\Models\Finding;
use App\Domains\Verification\Models\Evidence;
use App\Domains\Verification\Models\FieldVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::before(static fn (User $user, string $ability): ?bool => $user->hasRole('developer') ? true : null);

        Relation::enforceMorphMap([
            'user' => User::class,
            'agency' => Agency::class,
            'position' => Position::class,
            'policy_document' => PolicyDocument::class,
            'flagship_program' => FlagshipProgram::class,
            'action_plan' => ActionPlan::class,
            'indicator_target' => IndicatorTarget::class,
            'indicator_achievement' => IndicatorAchievement::class,
            'sub_activity' => SubActivity::class,
            'public_service' => PublicService::class,
            'geo_feature' => GeoFeature::class,
            'public_issue' => PublicIssue::class,
            'evidence' => Evidence::class,
            'field_visit' => FieldVisit::class,
            'finding' => Finding::class,
            'data_source' => DataSource::class,
        ]);
    }
}
