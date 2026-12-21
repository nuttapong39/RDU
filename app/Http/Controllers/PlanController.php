<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CaseReview;
use App\Models\ImprovementPlan;
use App\Models\RduIndicator;
use App\Services\RduCalculationService;
use App\Support\OverviewChart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the PCT meeting decided to do about a KPI (CONTEXT.md: แผนแก้ไข). Anyone signed in may look; recording needs the grant. Never deleted. */
class PlanController extends Controller
{
    public function __construct(private RduCalculationService $calc) {}

    public function index(): View
    {
        $indicators = RduIndicator::active()->ordered()->get();
        $year       = $this->calc->currentFiscalYear();
        $current    = $this->calc->getOrCalculateMany($indicators, $year, 0)->keyBy(fn ($i) => $i['indicator']->code);
        $trends     = $this->calc->getOverviewTrends($indicators, $year);
        $changes    = $indicators->mapWithKeys(fn (RduIndicator $i) => [$i->code => OverviewChart::monthChange($trends[$i->code] ?? null, $i->target_direction)]);

        // Open plans past their date first, then the other open ones by date; finished and cancelled last.
        $plans = ImprovementPlan::get()->sortBy(fn (ImprovementPlan $p) => [
            $p->status === 'doing' ? ($p->isOverdue() ? 0 : 1) : 2,
            $p->due_date?->toDateString() ?? '9999-12-31',
        ])->values();

        return view('dashboard.plans.index', [
            'plans'      => $plans,
            'indicators' => $indicators,
            'current'    => $current,
            'changes'    => $changes,
            'verdicts'   => CaseReview::selectRaw('kpi_code, result, count(*) as n')->groupBy('kpi_code', 'result')->get()->groupBy('kpi_code'),
            'year'       => $year,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kpi_code' => ['required', 'string', Rule::exists('rdu_indicators', 'code')],
            'problem'  => ['required', 'string', 'max:2000'],
            'action'   => ['required', 'string', 'max:2000'],
            'owner'    => ['required', 'string', 'max:120'],
            'due_date' => ['nullable', 'date'],
        ]);

        $plan = ImprovementPlan::create($data + ['status' => 'doing', 'user_id' => $request->user()->id]);
        AuditLog::record('improvement_plan.create', ['subject' => $plan->kpi_code, 'new_value' => ['id' => $plan->id]]);

        return redirect()->route('plans.index')->with('success', 'บันทึกแผนแก้ไขแล้ว');
    }

    public function update(Request $request, ImprovementPlan $plan): RedirectResponse
    {
        $data = $request->validate([
            'status'   => ['required', Rule::in(array_keys(ImprovementPlan::STATUSES))],
            'action'   => ['sometimes', 'string', 'max:2000'],
            'owner'    => ['sometimes', 'string', 'max:120'],
            'due_date' => ['sometimes', 'nullable', 'date'],
        ]);

        $old = $plan->only(['status', 'action', 'owner', 'due_date']);
        $plan->update($data);
        AuditLog::record('improvement_plan.update', ['subject' => $plan->kpi_code, 'old_value' => $old, 'new_value' => $plan->only(['status', 'action', 'owner', 'due_date'])]);

        return redirect()->route('plans.index')->with('success', 'แก้ไขแผนแล้ว');
    }
}
