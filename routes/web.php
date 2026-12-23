<?php

use App\Http\Controllers\Admin\CaseReviewerController;
use App\Http\Controllers\Admin\DatabaseConfigController;
use App\Http\Controllers\Admin\DrugCodeEditorController;
use App\Http\Controllers\Admin\FacilityController;
use App\Http\Controllers\Admin\InstallationController;
use App\Http\Controllers\Admin\FontConfigController;
use App\Http\Controllers\Admin\HistoryController;
use App\Http\Controllers\Admin\VersionController;
use App\Http\Controllers\Admin\MophAlertController;
use App\Http\Controllers\Admin\ProviderIdController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ProviderIdLoginController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\CountingMethodController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DrugCodeSetController;
use App\Http\Controllers\FacilityLogoController;
use App\Http\Controllers\HdcComparisonController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\SetupController;
use Illuminate\Support\Facades\Route;

// ---- Public ----
Route::get('/', fn () => redirect()->route('dashboard'));

// The hospital's logo is shown on the login page too, so it is served without signing in.
Route::get('/facility/logo', FacilityLogoController::class)->name('facility.logo');

// ---- Setup wizard (ADR 0006): exists only until the setup is finished ----
Route::prefix('setup')->name('setup.')->middleware('setup.open')->group(function () {
    Route::get('/', [SetupController::class, 'index'])->name('index');
    Route::post('/code', [SetupController::class, 'enter'])->middleware('throttle:10,1,setup-code')->name('code');
    Route::middleware('setup.access')->group(function () {
        Route::get('/permissions', [SetupController::class, 'permissions'])->name('permissions');
        Route::get('/admins', [SetupController::class, 'admins'])->name('admins');
        Route::get('/officers', [SetupController::class, 'officers'])->middleware('throttle:60,1,setup-officers')->name('officers');
        // checks a HOSxP password, so it is throttled like /login
        Route::post('/admins', [SetupController::class, 'saveAdmins'])->middleware('throttle:5,1,setup-admins')->name('admins.save');
        Route::post('/finish', [SetupController::class, 'finish'])->name('finish');
    });
});

// ---- Auth ----
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1');
    // Named limiters: without a name they would share, and use up, the five tries of the password form.
    Route::get('/login/provider-id', [ProviderIdLoginController::class, 'start'])->middleware('throttle:20,1,provider-id')->name('provider-id.start');
    Route::get('/login/provider-id/account', [ProviderIdLoginController::class, 'choose'])->name('provider-id.choose');
    Route::post('/login/provider-id/account', [ProviderIdLoginController::class, 'pick'])->middleware('throttle:20,1,provider-id-pick')->name('provider-id.pick');
});
// Not for guests only: an admin testing the connection comes back here too. ProviderIdSettings::CALLBACK_PATH names it.
Route::get('/login/provider-id/callback', [ProviderIdLoginController::class, 'callback'])->middleware('throttle:20,1,provider-id-callback')->name('provider-id.callback');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

// ---- Dashboard (auth required) ----
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/kpi/{code}', [DashboardController::class, 'kpi'])->name('dashboard.kpi');
    Route::get('/dashboard/kpi/{code}/hdc', [HdcComparisonController::class, 'show'])->name('dashboard.kpi.hdc');
    Route::get('/dashboard/drug-code-sets', [DrugCodeSetController::class, 'index'])->name('drug-code-sets.index');
    Route::middleware('can:edit-drug-code-sets')->group(function () {
        Route::get('/dashboard/drug-code-sets/catalog', [DrugCodeSetController::class, 'catalog'])->name('drug-code-sets.catalog');
        Route::get('/dashboard/drug-code-sets/lab-items', [DrugCodeSetController::class, 'labItems'])->name('drug-code-sets.lab-items');
        Route::get('/dashboard/drug-code-sets/{set}/check', [DrugCodeSetController::class, 'check'])->name('drug-code-sets.check');
        Route::post('/dashboard/drug-code-sets/{set}/check/keep', [DrugCodeSetController::class, 'keep'])->name('drug-code-sets.check-keep');
        Route::put('/dashboard/drug-code-sets/kpi/{code}', [DrugCodeSetController::class, 'setActive'])->name('drug-code-sets.kpi-active');
        Route::put('/dashboard/drug-code-sets/{set}', [DrugCodeSetController::class, 'update'])->name('drug-code-sets.update');
    });
    Route::get('/dashboard/counting-methods', [CountingMethodController::class, 'index'])->name('dashboard.counting-methods');

    // Cases to review and improvement plans (docs/adr/0009): everyone signed in may look; recording needs the grant.
    Route::get('/dashboard/cases', [CaseController::class, 'index'])->name('cases.index');
    Route::get('/dashboard/cases/{code}', [CaseController::class, 'show'])->name('cases.show');
    Route::get('/dashboard/cases/{code}/visit/{key}', [CaseController::class, 'detail'])->where('key', '[A-Za-z0-9-]+')->middleware('throttle:120,1')->name('cases.detail');
    Route::get('/dashboard/plans', [PlanController::class, 'index'])->name('plans.index');
    Route::middleware('can:review-cases')->group(function () {
        Route::post('/dashboard/cases/{code}/reviews', [CaseController::class, 'review'])->middleware('throttle:120,1')->name('cases.review');
        Route::post('/dashboard/plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('/dashboard/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
    });
});

// ---- Admin (auth required) ----
// The HOSxP connection is also step 1 of the setup wizard, before any admin exists.
Route::middleware('admin.or.setup')->prefix('admin')->name('admin.')->group(function () {
    Route::get('/settings/database', [DatabaseConfigController::class, 'show'])->name('database.show');
    Route::post('/settings/database', [DatabaseConfigController::class, 'update'])->name('database.update');
    Route::post('/settings/database/test', [DatabaseConfigController::class, 'test'])->name('database.test');
});
Route::middleware(['auth', 'can:manage-settings'])->prefix('admin')->name('admin.')->group(function () {
    Route::post('/settings/fonts', [FontConfigController::class, 'update'])->name('fonts.update');
    Route::post('/settings/fonts/reset', [FontConfigController::class, 'reset'])->name('fonts.reset');
    Route::get('/facility', [FacilityController::class, 'show'])->name('facility.show');
    Route::post('/facility', [FacilityController::class, 'update'])->name('facility.update');
    Route::get('/provider-id', [ProviderIdController::class, 'show'])->name('provider-id.show');
    Route::post('/provider-id', [ProviderIdController::class, 'update'])->name('provider-id.update');
    Route::post('/provider-id/test', [ProviderIdController::class, 'test'])->name('provider-id.test');
    Route::get('/moph-alert', [MophAlertController::class, 'show'])->name('moph-alert.show');
    Route::post('/moph-alert', [MophAlertController::class, 'update'])->name('moph-alert.update');
    Route::post('/moph-alert/test', [MophAlertController::class, 'test'])->middleware('throttle:6,1')->name('moph-alert.test');
    Route::middleware('can:view-installations')->group(function () {
        Route::get('/installations', [InstallationController::class, 'index'])->name('installations.index');
        Route::post('/installations/visibility', [InstallationController::class, 'visibility'])->name('installations.visibility');
    });
    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
    Route::get('/version', [VersionController::class, 'show'])->name('version.show');
    Route::post('/version/recheck', [VersionController::class, 'recheck'])->middleware('throttle:6,1')->name('version.recheck');
    Route::get('/case-reviewers', [CaseReviewerController::class, 'index'])->name('case-reviewers.index');
    Route::post('/case-reviewers', [CaseReviewerController::class, 'store'])->name('case-reviewers.store');
    Route::delete('/case-reviewers/{reviewer}', [CaseReviewerController::class, 'destroy'])->name('case-reviewers.destroy');
    Route::get('/drug-code-editors', [DrugCodeEditorController::class, 'index'])->name('drug-code-editors.index');
    Route::post('/drug-code-editors', [DrugCodeEditorController::class, 'store'])->name('drug-code-editors.store');
    Route::delete('/drug-code-editors/{editor}', [DrugCodeEditorController::class, 'destroy'])->name('drug-code-editors.destroy');
});
