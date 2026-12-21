<?php

namespace App\Providers;

use App\DataSources\HosxpRduDataSource;
use App\DataSources\MockRduDataSource;
use App\DataSources\RduDataSourceInterface;
use App\DataSources\UnconfiguredRduDataSource;
use App\Database\ReadonlyConnection;
use App\Models\CaseReviewer;
use App\Models\RduIndicator;
use App\Queries\Kpi\Antibiotic\AccidentWoundAntibioticQuery;
use App\Queries\Kpi\Antibiotic\AcuteDiarrheaAntibioticQuery;
use App\Queries\Kpi\Antibiotic\FreshAccidentWoundAntibioticQuery;
use App\Queries\Kpi\Antibiotic\NormalDeliveryAntibioticQuery;
use App\Queries\Kpi\Antibiotic\RespiratoryInfectionAntibioticQuery;
use App\Queries\Kpi\ChronicDisease\MetforminDiabetesQuery;
use App\Queries\Kpi\PatientSafety\AsthmaInhaledCorticosteroidQuery;
use App\Queries\Kpi\PatientSafety\ChildRespiratoryNonSedatingQuery;
use App\Queries\Kpi\PatientSafety\CkdNsaidQuery;
use App\Queries\Kpi\PatientSafety\ElderlyLongActingBenzodiazepineQuery;
use App\Queries\Kpi\PatientSafety\NsaidDuplicationQuery;
use App\Queries\Kpi\PatientSafety\RasDualBlockadeQuery;
use App\Services\DrugCodeSetService;
use App\Services\FacilityProfileService;
use App\Services\InstallationRegistryService;
use App\Services\SetupState;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FacilityProfileService::class);
        $this->app->singleton(SetupState::class);

        // One instance per request, so the KPI queries share a single read of each drug code set.
        $this->app->singleton(DrugCodeSetService::class);

        $this->app->singleton(HosxpRduDataSource::class, function ($app) {
            return new HosxpRduDataSource([
                'KPI01' => $app->make(AccidentWoundAntibioticQuery::class),
                'KPI02' => $app->make(FreshAccidentWoundAntibioticQuery::class),
                'KPI03' => $app->make(NormalDeliveryAntibioticQuery::class),
                'KPI04' => $app->make(RespiratoryInfectionAntibioticQuery::class),
                'KPI05' => $app->make(AcuteDiarrheaAntibioticQuery::class),
                'KPI07' => $app->make(NsaidDuplicationQuery::class),
                'KPI08' => $app->make(AsthmaInhaledCorticosteroidQuery::class),
                'KPI09' => $app->make(CkdNsaidQuery::class),
                'KPI10' => $app->make(MetforminDiabetesQuery::class),
                'KPI11' => $app->make(ChildRespiratoryNonSedatingQuery::class),
                'KPI12' => $app->make(RasDualBlockadeQuery::class),
                'KPI13' => $app->make(ElderlyLongActingBenzodiazepineQuery::class),
            ]);
        });

        $this->app->bind(RduDataSourceInterface::class, function ($app) {
            // Fake figures only ever in the test suite; an unconfigured app shows "no data", never mock numbers.
            if ($app->environment('testing')) {
                return $app->make(MockRduDataSource::class);
            }
            if (! $app->make(\App\Services\DatabaseConfigService::class)->hasConfig()) {
                return $app->make(UnconfiguredRduDataSource::class);
            }
            return $app->make(HosxpRduDataSource::class);
        });
    }

    public function boot(): void
    {
        // The packaged PHP (ADR 0005) has no CA bundle, so every HTTPS call (HDC, new-version check, check-in) failed.
        // Let curl use the Windows certificate store; an install that sets its own bundle in php.ini keeps it.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && ! ini_get('curl.cainfo')) {
            Http::globalOptions(['curl' => [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA]]);
        }

        // The HOSxP connection is built from rdu_database.json when first used, not at boot:
        // `config:cache` would otherwise write the decrypted password into bootstrap/cache/config.php,
        // and artisan commands that never touch HOSxP would need to read the file. Building it here
        // also re-attaches the read-only guard every time the connection is (re)made, e.g. after a purge.
        $this->app['db']->extend('rdu', function (array $config, string $name) {
            if (! $this->app->environment('testing')) {
                $configService = $this->app->make(\App\Services\DatabaseConfigService::class);
                if ($configService->hasConfig()) {
                    $config = array_merge($config, $configService->getConnectionConfig());
                }
            }

            $connection = $this->app['db.factory']->make($config, $name);
            ReadonlyConnection::installOn($connection);

            return $connection;
        });

        // The sidebar's "ภาพรวม N ตัวชี้วัด" follows the KPIs switched on (rdu_indicators.is_active).
        // A KPI not configured yet (no drug code sets) is not counted (CONTEXT.md: ยังไม่ตั้งค่า).
        View::composer('layouts.dashboard', function ($view) {
            // Pages that calculate KPIs bring their own list; the others get it from the last snapshot.
            if (! array_key_exists('kpiByCategory', $view->getData())) {
                $view->with($this->app->make(\App\View\SidebarKpiList::class)->viewData());
            }

            $sets         = $this->app->make(DrugCodeSetService::class);
            $codes        = RduIndicator::active()->pluck('code');
            $unconfigured = $codes->reject(fn ($code) => $sets->isKpiConfigured($code))->count();

            $view->with('activeKpiCount', $codes->count() - $unconfigured)->with('unconfiguredKpiCount', $unconfigured);
        });

        // Settings pages sit in the dashboard like any module; during first-time setup they belong to the wizard.
        View::composer(['admin.database.show', 'admin.drug-code-editors.index', 'admin.facility.index'], function ($view) {
            $view->with('pageLayout', $this->app->make(SetupState::class)->isComplete() ? 'layouts.dashboard' : 'layouts.admin');
        });

        // The step list beside every wizard page. A visitor who has not entered the facility code sees the names only.
        View::composer('layouts.admin', function ($view) {
            $open = $this->app->make(SetupState::class)->mayUseWizard(request());

            $view->with('setupOpenToVisitor', $open)
                ->with('setupSteps', array_map(
                    fn (array $step) => $open ? $step : array_merge($step, ['done' => false, 'enabled' => false]),
                    $this->app->make(\App\View\SetupSteps::class)->all()
                ));
        });

        // Every page that names the hospital reads it from the facility profile (CONTEXT.md: ข้อมูลสถานบริการ).
        View::composer(['layouts.*', 'auth.*', 'dashboard.*', 'admin.*'], function ($view) {
            $view->with('facility', $this->app->make(FacilityProfileService::class)->profile());
        });

        // System admins live in the database (ADR 0006); SETTINGS_ADMIN_USERNAMES is only read once, to import an older install's list.
        Gate::define('manage-settings', fn ($user) => $this->app->make(SetupState::class)->isAdmin($user->username));

        // The distributor's list of hospitals: an admin, on the install that holds the receiver's read key.
        Gate::define('view-installations', fn ($user) => $this->app->make(InstallationRegistryService::class)->canList()
            && $this->app->make(SetupState::class)->isAdmin($user->username));

        // "เข้าใช้ล่าสุด" in the registry is a date only. A failure here must never stop a sign-in.
        Event::listen(Login::class, fn () => rescue(fn () => $this->app->make(InstallationRegistryService::class)->recordLogin()));

        // Admins always may; other users only when an admin granted it (admin/drug-code-editors).
        Gate::define('edit-drug-code-sets', fn ($user) => DrugCodeSetService::userCanEdit($user));

        // Recording a case review or an improvement plan: only people an admin granted, admins included (docs/adr/0009).
        Gate::define('review-cases', fn ($user) => CaseReviewer::allows($user));
    }
}
