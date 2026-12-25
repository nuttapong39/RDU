<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SanitizesDateParams;
use App\Models\AuditLog;
use App\Models\CaseReview;
use App\Models\RduIndicator;
use App\Services\CaseAssessmentService;
use App\Services\CaseDetailService;
use App\Services\CaseReviewService;
use App\Services\DrugCodeSetService;
use App\Services\RduCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * The cases of a KPI a pharmacist should look at, and the verdict on each (CONTEXT.md: เคสที่ต้องทบทวน, ผลการทบทวนเคส).
 * Anyone signed in may look (docs/adr/0009); only people an admin granted may record. A verdict never moves a KPI figure.
 */
class CaseController extends Controller
{
    use SanitizesDateParams;

    private const PER_PAGE = 50;

    public function __construct(
        private CaseReviewService $cases,
        private CaseDetailService $details,
        private CaseAssessmentService $assessments,
        private RduCalculationService $calc,
        private DrugCodeSetService $drugSets,
    ) {}

    /** Choose a KPI: those short of their target first. */
    public function index(Request $request): View
    {
        [$year, $month, $quarter] = $this->period($request);
        $indicators = RduIndicator::active()->ordered()->get();
        $items = $quarter
            ? $this->calc->getOrCalculateManyForQuarter($indicators, $year, $quarter)
            : $this->calc->getOrCalculateMany($indicators, $year, $month);

        $rank = ['fail' => 0, 'warning' => 1, 'pass' => 2, 'na' => 3, 'not_configured' => 4];

        return view('dashboard.cases.index', [
            'items'   => $items->sortBy(fn ($i) => $rank[$i['status']] ?? 5)->values(),
            'year'    => $year, 'month' => $month, 'quarter' => $quarter,
            'yearOptions' => $this->calc->fiscalYearOptions(4), 'monthOptions' => RduCalculationService::thaiMonths(),
        ]);
    }

    public function show(Request $request, string $code): View
    {
        $indicator = RduIndicator::active()->where('code', strtoupper($code))->firstOrFail();
        [$year, $month, $quarter] = $this->period($request);

        // A KPI with no drug code set, or one still read from HDC, has no case rows to list.
        $available = $this->drugSets->isKpiConfigured($indicator->code) && $indicator->hasHosxpQuery();
        $cases     = $available ? $this->cases->cases($indicator, $year, $month, $quarter) : collect();

        $criteria = $available && $this->assessments->hasCriteria($indicator)
            ? $this->assessments->sorted($indicator, $cases, $request->input('criteria'), $request->input('group'))
            : null;
        $listed   = $criteria['cases'] ?? $cases;

        $page      = max(1, (int) $request->input('page', 1));
        $paginator = new LengthAwarePaginator(
            $listed->forPage($page, self::PER_PAGE)->values(), $listed->count(), self::PER_PAGE, $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );
        // Every verdict of the KPI, read once: a year's list can be thousands of cases, too many to bind into one IN (...) on SQLite.
        $verdicts = CaseReview::where('kpi_code', $indicator->code)->get()->toBase()->keyBy('case_key');   // base: Eloquent's only() filters by id
        $reviews  = $verdicts->only($paginator->pluck('key')->all());

        // Who opened which list, never which patients (the page itself carries the HN, the log does not).
        if ($page === 1) {
            AuditLog::record('case_list.view', [
                'subject'   => $indicator->code,
                'new_value' => ['year' => $year, 'month' => $month, 'quarter' => $quarter, 'cases' => $cases->count()],
            ]);
        }

        return view('dashboard.cases.show', [
            'indicator' => $indicator, 'available' => $available, 'cases' => $paginator, 'total' => $cases->count(),
            'reviews'   => $reviews, 'year' => $year, 'month' => $month, 'quarter' => $quarter,
            'wantsDrug' => ! $indicator->receivingDrugIsGood(),
            'tally'     => $verdicts->only($cases->pluck('key')->all())->countBy('result'),
            'criteria'  => $criteria,
        ]);
    }

    /**
     * The window of one case: the whole visit, read from HOSxP now. Only a visit on this KPI's list for this period can be
     * opened — a visit number typed into the address is not a way to read any patient's record. Each opening is logged
     * with who and which visit, never the HN or the name (docs/adr/0009).
     */
    public function detail(Request $request, string $code, string $key): View
    {
        $indicator = RduIndicator::active()->where('code', strtoupper($code))->firstOrFail();
        [$year, $month, $quarter] = $this->period($request);

        $case = $this->cases->cases($indicator, $year, $month, $quarter)->firstWhere('key', $key);
        abort_if($case === null || $case['inpatient'], 404);

        AuditLog::record('case.view', [
            'subject'   => $indicator->code,
            'new_value' => ['case_key' => $case['key'], 'year' => $year, 'month' => $month, 'quarter' => $quarter],
        ]);

        return view('dashboard.cases.detail', [
            'indicator' => $indicator, 'case' => $case, 'visit' => $this->details->forVisit($indicator, $case['key']),
            'review'    => CaseReview::with('user')->where(['kpi_code' => $indicator->code, 'case_key' => $case['key']])->first(),
            'wantsDrug' => ! $indicator->receivingDrugIsGood(),
            'canReview' => Gate::allows('review-cases'),
            'assessment' => $this->assessments->hasCriteria($indicator) ? $this->assessments->assess($indicator, collect([$case]))['results'][$case['key']] : null,
            'approvedOn' => $this->assessments->approvedOn($indicator),
        ]);
    }

    public function review(Request $request, string $code): JsonResponse
    {
        $indicator = RduIndicator::active()->where('code', strtoupper($code))->firstOrFail();

        $data = $request->validate([
            'case_key' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/'],
            'result'   => ['required', 'in:'.implode(',', array_keys(CaseReview::RESULTS))],
            'note'     => ['nullable', 'string', 'max:1000'],
        ]);

        // Only a case that is on the KPI's list for the period being looked at (a HN or a made-up number is not).
        [$year, $month, $quarter] = $this->period($request);
        if (! $this->cases->cases($indicator, $year, $month, $quarter)->contains('key', $data['case_key'])) {
            return response()->json(['message' => 'เคสนี้ไม่อยู่ในรายการของตัวชี้วัดนี้'], 422);
        }

        // A second reviewer replaces the first verdict, so the log keeps what it was before.
        $before = CaseReview::where(['kpi_code' => $indicator->code, 'case_key' => $data['case_key']])->value('result');
        $review = CaseReview::updateOrCreate(
            ['kpi_code' => $indicator->code, 'case_key' => $data['case_key']],
            ['result' => $data['result'], 'note' => $data['note'] ?? null, 'user_id' => $request->user()->id],
        );
        AuditLog::record('case_review.save', ['subject' => $indicator->code, 'old_value' => $before === null ? null : ['result' => $before],
            'new_value' => ['case_key' => $data['case_key'], 'result' => $data['result']]]);

        return response()->json([
            'result' => $review->result,
            'label'  => CaseReview::RESULTS[$review->result],
            'note'   => $review->note,
            'by'     => $request->user()->name,
            'at'     => $review->updated_at?->timezone('Asia/Bangkok')->format('Y-m-d H:i'),
        ]);
    }

    /** @return array{0: int, 1: int, 2: ?int} */
    private function period(Request $request): array
    {
        $year    = $this->sanitizeYear((int) $request->input('year', $this->calc->currentFiscalYear()));
        $quarter = $this->sanitizeQuarter($request->input('quarter'));
        $month   = $quarter ? 0 : $this->sanitizeMonth((int) $request->input('month', 0));

        return [$year, $month, $quarter];
    }
}
