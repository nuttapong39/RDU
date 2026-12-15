<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SanitizesDateParams;
use App\Models\RduIndicator;
use App\Services\CountingMethodService;
use App\Services\DoctorAliasService;
use App\Services\DrugCodeSetService;
use App\Services\RduCalculationService;
use App\Services\RduQueryService;
use App\Services\StatusSnapshotService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    use SanitizesDateParams;

    public function __construct(
        private RduCalculationService $calcService,
        private RduQueryService $queryService,
        private DoctorAliasService $aliasService,
        private CountingMethodService $countingMethods,
        private StatusSnapshotService $statusSnapshot,
        private DrugCodeSetService $drugSets,
    ) {}

    public function index(Request $request): View
    {
        $year  = $this->sanitizeYear((int) $request->input('year',  $this->calcService->currentFiscalYear()));
        $month = $this->sanitizeMonth((int) $request->input('month', 0));

        $indicators = RduIndicator::active()->ordered()->get();
        $kpiData    = $this->calcService->getOrCalculateMany($indicators, $year, $month);

        // The login page shows the current fiscal year's whole-year statuses (CONTEXT.md: ภาพสถานะล่าสุด).
        if ($year === $this->calcService->currentFiscalYear() && $month === 0) {
            $this->statusSnapshot->record($year, $kpiData);
        }

        // CONTEXT.md เคสน้อย: a few cases still get a status, but the viewer is told how few.
        $kpiData = $kpiData->map(fn ($i) => $i + [
            'small_sample' => $i['denominator'] > 0 && $i['denominator'] < self::SMALL_SAMPLE_MIN,
        ]);

        // Month-by-month figures for the trend chart, sparklines and heatmap: always the whole fiscal year,
        // whatever month the cards above are filtered to.
        $trends = $this->calcService->getOverviewTrends($indicators, $year);

        $summary       = $this->calcService->summarize($kpiData->pluck('status')->all());
        $kpiByCategory = $kpiData->groupBy(fn ($i) => $i['indicator']->category);

        // Every KPI short of its target, failures first, then furthest from the target (direction-corrected).
        $attention = $kpiData
            ->filter(fn ($i) => in_array($i['status'], ['fail', 'warning'], true))
            ->sortBy([
                fn ($a, $b) => ($a['status'] === 'fail' ? 0 : 1) <=> ($b['status'] === 'fail' ? 0 : 1),
                fn ($a, $b) => $this->shortfall($b) <=> $this->shortfall($a),
            ])
            ->values();

        return view('dashboard.index', [
            'kpiData'        => $kpiData,
            'kpiByCategory'  => $kpiByCategory,
            'categories'     => $this->categories(),
            'summary'        => $summary,
            'attention'      => $attention,
            'smallSampleMin' => self::SMALL_SAMPLE_MIN,
            'trends'         => $trends,
            'fiscalMonths'   => $this->fiscalMonthLabels($year),
            'year'           => $year,
            'month'          => $month,
            'yearOptions'    => $this->calcService->fiscalYearOptions(4),
            'monthOptions'   => RduCalculationService::thaiMonths(),
        ]);
    }

    /** @return list<string> short Thai month names of a fiscal year, October first */
    private function fiscalMonthLabels(int $year): array
    {
        $short = RduCalculationService::thaiMonthsShort();

        return array_map(fn (array $m) => $short[$m['month']], $this->calcService->fiscalYearMonths($year));
    }

    /** Percentage points a result falls short of its target; negative when it meets it. */
    private function shortfall(array $item): float
    {
        $gap = (float) $item['percentage'] - (float) $item['indicator']->target_value;

        return $item['indicator']->target_direction === 'higher' ? -$gap : $gap;
    }

    /** A denominator below this is a small sample (CONTEXT.md: เคสน้อย) — one case swings the rate. */
    private const SMALL_SAMPLE_MIN = 5;

    /** Cap on distinct bars shown in the drug-usage chart before folding the rest into "อื่นๆ". */
    private const DRUG_USAGE_TOP_N = 12;

    /** Ranked ICD-10 codes shown before folding the rest into an "อื่นๆ" donut slice. */
    private const ICD10_TOP_N = 10;

    /** Doctors with fewer visits than this are excluded from red/green judgement in the doctor-rate table (too few cases for the rate to be meaningful) — still listed, just ungraded. */
    private const DOCTOR_RATE_MIN_VISITS = self::SMALL_SAMPLE_MIN;

    public function kpi(Request $request, string $code): View
    {
        $year    = $this->sanitizeYear((int) $request->input('year', $this->calcService->currentFiscalYear()));
        $quarter = $this->sanitizeQuarter($request->input('quarter'));
        $month   = $quarter ? 0 : $this->sanitizeMonth((int) $request->input('month', 0));

        $indicator     = RduIndicator::active()->where('code', strtoupper($code))->firstOrFail();
        $allIndicators = RduIndicator::active()->ordered()->get();

        // No drug code sets yet: an empty page with a card and a button to the settings (CONTEXT.md: ยังไม่ตั้งค่า).
        if (! $this->drugSets->isKpiConfigured($indicator->code)) {
            $kpiData = $quarter
                ? $this->calcService->getOrCalculateManyForQuarter($allIndicators, $year, $quarter)
                : $this->calcService->getOrCalculateMany($allIndicators, $year, $month);

            return view('dashboard.kpi-not-configured', [
                'indicator'     => $indicator,
                'missingSets'   => $this->drugSets->missingSets($indicator->code),
                'kpiByCategory' => $kpiData->groupBy(fn ($i) => $i['indicator']->category),
                'categories'    => $this->categories(),
                'year'          => $year,
                'month'         => $month,
            ]);
        }

        $trendData = $this->calcService->getTrend($indicator, $year);

        if ($quarter) {
            $item        = $this->calcService->getOrCalculateQuarter($indicator, $year, $quarter);
            $allDetails  = $this->queryService->getDetailsForQuarter($indicator->code, $year, $quarter);
            $kpiData     = $this->calcService->getOrCalculateManyForQuarter($allIndicators, $year, $quarter);
        } else {
            $item        = $this->calcService->getOrCalculate($indicator, $year, $month);
            $allDetails  = $this->queryService->getDetails($indicator->code, $year, $month);
            $kpiData     = $this->calcService->getOrCalculateMany($allIndicators, $year, $month);
        }

        // Feature charts (drug usage / ICD-10 ranking / doctor rate) and the quarterly-summary zone
        // are only meaningful for KPIs with real detail data — the rest are still query stubs.
        // Deep-dive charts need HOSxP case-level detail, so only KPIs whose HOSxP query is implemented get them.
        $hasDeepDive  = $indicator->hasHosxpQuery();
        $drugUsage    = $hasDeepDive ? $this->aggregateDrugUsage($allDetails) : [];
        $icd10Ranking = $hasDeepDive ? $this->aggregateIcd10Ranking($allDetails) : ['items' => [], 'total' => 0];
        $doctorRate   = $hasDeepDive ? $this->aggregateDoctorRate($allDetails, $indicator) : [];
        $coverageBreakdown   = $hasDeepDive ? $this->aggregateCoverageBreakdown($allDetails) : [];
        $departmentBreakdown = $hasDeepDive ? $this->aggregateDepartmentBreakdown($allDetails) : [];
        $roomBreakdown       = $hasDeepDive ? $this->aggregateRoomBreakdown($allDetails) : [];
        $visitStats   = $this->aggregateVisitStats($allDetails, $indicator);

        $detailsGrandTotal = $allDetails->count();

        $kpiByCategory = $kpiData->groupBy(fn ($i) => $i['indicator']->category);

        // Per-quarter breakdown for this fiscal year — drives the 4 hero cards and the quarterly
        // pie chart (always all 4 quarters of $year, regardless of the page's own month/quarter filter).
        // An HDC-backed figure is a whole-year total only, so it cannot fill per-quarter cards.
        $fromHdc = ($item['source'] ?? 'hosxp') === 'hdc';
        $quarterlyBreakdown = collect([1, 2, 3, 4])->map(function (int $q) use ($indicator, $year, $fromHdc) {
            $result = $fromHdc
                ? ['numerator' => 0, 'denominator' => 0, 'percentage' => null, 'status' => 'na']
                : $this->calcService->getOrCalculateQuarter($indicator, $year, $q);
            return [
                'quarter'     => $q,
                'numerator'   => $result['numerator'],
                'denominator' => $result['denominator'],
                'percentage'  => $result['percentage'],
                'status'      => $result['status'],
            ];
        });

        return view('dashboard.kpi', [
            'item'               => $item,
            'quarterlyBreakdown' => $quarterlyBreakdown,
            'trendData'         => $trendData,
            'detailsGrandTotal' => $detailsGrandTotal,
            'year'              => $year,
            'month'             => $month,
            'quarter'           => $quarter,
            'kpiByCategory'     => $kpiByCategory,
            'categories'        => $this->categories(),
            'yearOptions'       => $this->calcService->fiscalYearOptions(4),
            'monthOptions'      => RduCalculationService::thaiMonths(),
            'drugUsage'         => $drugUsage,
            'icd10Ranking'      => $icd10Ranking,
            'doctorRate'        => $doctorRate,
            'coverageBreakdown'   => $coverageBreakdown,
            'departmentBreakdown' => $departmentBreakdown,
            'roomBreakdown'       => $roomBreakdown,
            'doctorRateMinVisits'   => self::DOCTOR_RATE_MIN_VISITS,
            'doctorRateThreshold'   => $this->doctorRateThreshold($indicator),
            'visitStats'        => $visitStats,
            'hasDeepDive'       => $hasDeepDive,
            'countingMethod'    => $this->countingMethods->describe($indicator),
        ]);
    }

    /**
     * Per-attending-doctor antibiotic rate: (visits where that doctor's patient got an antibiotic)
     * / (total visits attended by that doctor) — a true rate, not just a prescription count, since
     * the attending-doctor field is populated on every visit (ATB or not), unlike the prescribing
     * `doctor` field which is only set when an antibiotic was actually dispensed. Every doctor is
     * shown; visits with no attending-doctor code are bucketed separately as "ไม่ระบุแพทย์" (returned
     * as `unknown`, never assigned an alias or graded pass/fail — not a real, accountable person).
     *
     * Row shape isn't uniform across KPIs: KPI01 exposes both `attending_doctor`/`attending_doctor_code`
     * (attending) and `doctor` (prescribing) as distinct keys; KPI03/KPI04/KPI05 only carry one doctor
     * column, keyed `doctor`/`doctor_code`, which already means attending for those three. Checking
     * the `attending_doctor_code` key first and falling back to `doctor_code` resolves correctly for
     * all four without per-KPI branching.
     *
     * Doctor identity is masked to a stable per-doctor alias (e.g. "DR-01") in this table — see
     * docs/adr/0002-doctor-identity-masked-in-web-ui-only.md. The alias is resolved from the RAW
     * `*_doctor_code` (HOSxP `doctor.code`), not the display string, so it survives name corrections.
     *
     * Grading (`red`) is direction-aware and intentionally strict (no "near miss" tier — see Q4 of
     * the KPI05-doctor-rate-table grilling session): KPI03's numerator is inverted (target_direction=
     * 'higher' — it counts visits that did NOT get an antibiotic, the opposite of KPI01/04/05), so a
     * doctor prescribing to 100% of cases (worst outcome) must never grade as green. `rate` shown to
     * the user always stays the plain ATB-received rate regardless of direction; only the red/green
     * call is direction-corrected. Doctors below DOCTOR_RATE_MIN_VISITS are returned with `graded =
     * false` — too few cases for the rate to mean anything, shown but never colored.
     *
     * @return array<int, array{code: string, real_name: ?string, total: int, atb: int, rate: float, red: bool, graded: bool, unknown: bool}>
     */
    private function aggregateDoctorRate(Collection $allDetails, RduIndicator $indicator): array
    {
        $groups = [];

        foreach ($allDetails as $row) {
            $doctorRaw = array_key_exists('attending_doctor', $row) ? $row['attending_doctor'] : ($row['doctor'] ?? null);
            $codeRaw   = array_key_exists('attending_doctor_code', $row) ? $row['attending_doctor_code'] : ($row['doctor_code'] ?? null);
            $doctor    = trim((string) $doctorRaw);
            $key       = $doctor !== '' ? trim((string) $codeRaw) : '__unknown__';

            $groups[$key] ??= ['real_name' => $doctor, 'total' => 0, 'atb' => 0];
            $groups[$key]['total']++;
            if (trim((string) ($row['drugitems_name'] ?? '')) !== '') {
                $groups[$key]['atb']++;
            }
        }

        $items = [];
        foreach ($groups as $key => $g) {
            $isUnknown = $key === '__unknown__';
            $rate      = RduCalculationService::percentage($g['atb'], $g['total']) ?? 0.0;
            $graded    = ! $isUnknown && $g['total'] >= self::DOCTOR_RATE_MIN_VISITS;

            $items[] = [
                'code'      => $isUnknown ? null : $this->aliasService->aliasFor($key),
                'real_name' => $isUnknown ? null : $g['real_name'],
                'total'     => $g['total'],
                'atb'       => $g['atb'],
                'rate'      => $rate,
                'red'       => $graded && $this->isDoctorRateRed($rate, $indicator),
                'graded'    => $graded,
                'unknown'   => $isUnknown,
            ];
        }

        // Worst offenders first, by the plain drug-received rate: highest first when the drug should be
        // avoided (antibiotics, NSAIDs, RAS — KPI03's inverted numerator only affects the red/green call),
        // lowest first when it should be given. The unknown-doctor bucket always sorts last.
        // Where getting the drug is the good outcome (KPI08: ICS for asthma), the LOWEST rate is the worst.
        $worstFirst = $indicator->receivingDrugIsGood()
            ? fn ($a, $b) => $a['rate'] <=> $b['rate']
            : fn ($a, $b) => $b['rate'] <=> $a['rate'];
        usort($items, fn ($a, $b) => $a['unknown'] <=> $b['unknown'] ?: $worstFirst($a, $b));

        return $items;
    }

    /**
     * Direction-aware, strict pass/fail for the doctor-rate table's 2-color scheme (no "near miss"
     * tier, unlike RduCalculationService::getStatus()) — exactly at the target counts as red, matching
     * the hospital-provided reference dashboard this table was modeled on.
     */
    private function isDoctorRateRed(float $rate, RduIndicator $indicator): bool
    {
        $threshold = $this->doctorRateThreshold($indicator);

        // Getting the drug is good (KPI08): too FEW patients on it is red. Exactly at the floor is green,
        // as getStatus() passes a 'higher' KPI at pct >= target.
        if ($indicator->receivingDrugIsGood()) {
            return $rate < $threshold;
        }

        // At a 0% target, 0% itself is the goal (green); any case at all is red.
        return $threshold <= 0
            ? $rate > 0
            : $rate >= $threshold;
    }

    /**
     * Where the red/green boundary sits on the plain ATB-received rate scale shown in the doctor-rate
     * table (bar width, dashed tick, legend text) — must match isDoctorRateRed()'s actual math, not
     * just echo $indicator->target_value directly. For 'lower' KPIs the two coincide (target_value IS
     * the rate threshold), but for 'higher' KPIs (KPI03) target_value is an avoidance-rate target
     * (e.g. 80%), while the flip point on the RECEIVED-rate scale this table plots is 100-target_value
     * (e.g. 20%) — using target_value directly there would draw the tick 60 points from where the
     * color actually changes. The flip only applies when the numerator is the cases WITHOUT the drug
     * (KPI03); where the numerator is the cases that got it (every other KPI, KPI08 included) the
     * received rate IS the KPI rate, whatever the direction.
     */
    private function doctorRateThreshold(RduIndicator $indicator): float
    {
        return $indicator->numeratorIsDrugReceived()
            ? $indicator->target_value
            : round(100 - $indicator->target_value, 2);
    }

    /**
     * Whole-period visit counts backing the "always visible" stat cards (VISIT total, VISIT with ATB,
     * gap from target) — shown for every KPI, not just the 4 with deep-dive data, since it only needs
     * $allDetails, which every KpiQueryInterface implementation returns (empty for stubs -> zeros/null).
     * gap_from_target is the plain signed `pct - target_value` shown as-is (matching the reference
     * dashboard, e.g. "-3.2%" for a 'lower' KPI sitting under target) — its sign reads differently
     * depending on target_direction, which is already shown separately ("ยิ่งสูง/ต่ำยิ่งดี") elsewhere
     * on the page, so this value is intentionally not direction-corrected a second time.
     *
     * `gap_is_good` is direction-aware even though the gap NUMBER itself isn't: for a 'lower' KPI a
     * negative gap is good (under target), but for a 'higher' KPI (KPI03) a negative gap is bad
     * (under target) — the same sign means opposite things depending on direction, so the color/
     * good-or-bad judgement can't be read off the sign alone.
     *
     * `atb_cost` sums the antibiotic-dispense cost (`opitemrece.sum_price`, the actual price charged at
     * dispense time — not the current drugitems catalog price, which can drift from historical charges)
     * across every row; non-ATB rows contribute 0 so this is equivalent to summing just the ATB-positive
     * subset. `avg_drug_items` is deliberately NOT antibiotic-scoped — per the reference dashboard's own
     * "ทุกชนิดรวมกัน" (all drug types combined) wording, it's the average COUNT OF ANY DISPENSED DRUG
     * (total_drug_items, an unfiltered per-visit count each of the 4 real query classes now provides)
     * across ALL visits in the period, not just the ones that got an antibiotic.
     *
     * @return array{total_visits: int, atb_visits: int, pct: ?float, gap_from_target: ?float, gap_is_good: ?bool, atb_cost: float, avg_drug_items: ?float}
     */
    private function aggregateVisitStats(Collection $allDetails, RduIndicator $indicator): array
    {
        $totalVisits = $allDetails->count();
        $atbVisits   = $allDetails->filter(fn ($row) => trim((string) ($row['drugitems_name'] ?? '')) !== '')->count();
        $pct         = RduCalculationService::percentage($atbVisits, $totalVisits);
        $gap         = $pct !== null ? round($pct - $indicator->target_value, 1) : null;
        $atbCost     = (float) $allDetails->sum(fn ($row) => $row['atb_cost'] ?? 0);
        $avgItems    = $totalVisits > 0 ? round($allDetails->sum(fn ($row) => $row['total_drug_items'] ?? 0) / $totalVisits, 1) : null;

        return [
            'total_visits'    => $totalVisits,
            'atb_visits'      => $atbVisits,
            'pct'             => $pct,
            'gap_from_target' => $gap,
            'gap_is_good'     => $gap !== null ? ($indicator->target_direction === 'higher' ? $gap >= 0 : $gap <= 0) : null,
            'atb_cost'        => $atbCost,
            'avg_drug_items'  => $avgItems,
        ];
    }

    /**
     * Per-coverage-type (สิทธิ์การรักษา, `pttype`) breakdown: visit count + ATB rate per group, sorted
     * by visit count descending (most common coverage type first — this is a distribution table, not
     * a graded pass/fail one like aggregateDoctorRate(), so there's no red/green here). Visits with no
     * coverage recorded are bucketed as "ไม่ระบุ" rather than dropped, same spirit as the doctor
     * table's unknown-doctor bucket. Groups with zero ATB cases are dropped entirely (not just hidden)
     * — this table is about antibiotic use per coverage type, so a group that never received one isn't
     * meaningful here, and cutting it keeps the list short enough for a single column.
     *
     * @return array<int, array{coverage: string, total: int, atb: int, rate: float}>
     */
    private function aggregateCoverageBreakdown(Collection $allDetails): array
    {
        $groups = [];

        foreach ($allDetails as $row) {
            $coverage = trim((string) ($row['coverage'] ?? ''));
            $key      = $coverage !== '' ? $coverage : 'ไม่ระบุ';

            $groups[$key] ??= ['total' => 0, 'atb' => 0];
            $groups[$key]['total']++;
            if (trim((string) ($row['drugitems_name'] ?? '')) !== '') {
                $groups[$key]['atb']++;
            }
        }

        $items = [];
        foreach ($groups as $coverage => $g) {
            if ($g['atb'] === 0) {
                continue;
            }
            $items[] = [
                'coverage' => $coverage,
                'total'    => $g['total'],
                'atb'      => $g['atb'],
                'rate'     => RduCalculationService::percentage($g['atb'], $g['total']) ?? 0.0,
            ];
        }

        usort($items, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $items;
    }

    /**
     * Per-department (แผนก, `spclty`) count of ATB-POSITIVE visits only — unlike the coverage
     * breakdown, this is a plain distribution (visit count only, no rate/%ATB column), matching the
     * reference dashboard's own department table, which only ever shows the subset of visits that
     * actually received an antibiotic. Visits with no department recorded are bucketed as "ไม่ระบุ".
     *
     * @return array<int, array{label: string, count: int}>
     */
    private function aggregateDepartmentBreakdown(Collection $allDetails): array
    {
        return $this->countAtbVisitsByGroup($allDetails, 'department');
    }

    /**
     * Per-room/ward (ห้องตรวจ for OPD KPIs via `kskdepartment.main_dep`, หอผู้ป่วย/ward for the one
     * IPT KPI via `ward` — both already unified under the same `room` row key by the 4 query classes)
     * count of ATB-POSITIVE visits only, same shape as the department breakdown. This stays
     * KPI-agnostic; only the Blade-side section label needs to know whether it's showing exam rooms
     * or wards.
     *
     * @return array<int, array{label: string, count: int}>
     */
    private function aggregateRoomBreakdown(Collection $allDetails): array
    {
        return $this->countAtbVisitsByGroup($allDetails, 'room');
    }

    /**
     * Shared grouping logic for aggregateDepartmentBreakdown()/aggregateRoomBreakdown(): filters to
     * ATB-positive rows, counts by the given row key, sorted by count descending.
     *
     * @return array<int, array{label: string, count: int}>
     */
    private function countAtbVisitsByGroup(Collection $allDetails, string $rowKey): array
    {
        $counts = [];

        foreach ($allDetails as $row) {
            if (trim((string) ($row['drugitems_name'] ?? '')) === '') {
                continue;
            }
            $value = trim((string) ($row[$rowKey] ?? ''));
            $key   = $value !== '' ? $value : 'ไม่ระบุ';
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        arsort($counts);

        $items = [];
        foreach ($counts as $label => $count) {
            $items[] = ['label' => $label, 'count' => $count];
        }

        return $items;
    }

    /**
     * Tallies ICD-10 diagnosis codes across the period's detail rows (dx is a comma-joined list of
     * every wound-qualifying code recorded per visit — already scoped to the KPI's own diagnosis
     * whitelist, not incidental comorbidities). Returns the top N by share of total occurrences
     * plus the sum of the remainder, and resolves human-readable descriptions only for the codes
     * actually shown (RduQueryService::getIcd10Descriptions is cached per-code, so repeat calls
     * across periods are cheap).
     *
     * @return array{items: array<int, array{code: ?string, name: ?string, tname: ?string, count: int, percent: float}>, total: int}
     */
    private function aggregateIcd10Ranking(Collection $allDetails): array
    {
        $counts = [];

        foreach ($allDetails as $row) {
            $raw = trim((string) ($row['dx'] ?? ''));
            if ($raw === '') {
                continue;
            }
            foreach (explode(',', $raw) as $code) {
                $code = trim($code);
                if ($code === '') {
                    continue;
                }
                $counts[$code] = ($counts[$code] ?? 0) + 1;
            }
        }

        $total = array_sum($counts);
        if ($total === 0) {
            return ['items' => [], 'total' => 0];
        }

        arsort($counts);
        $top        = array_slice($counts, 0, self::ICD10_TOP_N, true);
        $otherCount = $total - array_sum($top);

        $descriptions = $this->queryService->getIcd10Descriptions(array_keys($top));

        $items = [];
        foreach ($top as $code => $count) {
            $desc = $descriptions[$code] ?? null;
            $items[] = [
                'code'    => $code,
                'name'    => $desc['name'] ?? null,
                'tname'   => $desc['tname'] ?? null,
                'count'   => $count,
                'percent' => round($count / $total * 100, 1),
            ];
        }
        if ($otherCount > 0) {
            $items[] = [
                'code'    => null,
                'name'    => null,
                'tname'   => 'อื่นๆ',
                'count'   => $otherCount,
                'percent' => round($otherCount / $total * 100, 1),
            ];
        }

        return ['items' => $items, 'total' => $total];
    }

    /**
     * Tallies antibiotic drug names across the period's detail rows (drugitems_name is a
     * semicolon-joined list of every distinct drug dispensed in that visit, empty for non-ATB
     * visits) — grouped on the raw full string (name+strength+units), not a parsed generic name,
     * since cardinality is low in practice (confirmed ~7 distinct values per quarter). Returns the
     * top N by share of total occurrences, folding the remainder into an "อื่นๆ" bucket.
     *
     * @return array<int, array{name: string, count: int, percent: float}>
     */
    private function aggregateDrugUsage(Collection $allDetails): array
    {
        $counts = [];

        foreach ($allDetails as $row) {
            $raw = trim((string) ($row['drugitems_name'] ?? ''));
            if ($raw === '') {
                continue;
            }
            foreach (explode(';', $raw) as $drug) {
                $drug = trim($drug);
                if ($drug === '') {
                    continue;
                }
                $counts[$drug] = ($counts[$drug] ?? 0) + 1;
            }
        }

        $total = array_sum($counts);
        if ($total === 0) {
            return [];
        }

        arsort($counts);
        $top        = array_slice($counts, 0, self::DRUG_USAGE_TOP_N, true);
        $otherCount = $total - array_sum($top);

        $result = [];
        foreach ($top as $name => $count) {
            $result[] = ['name' => $name, 'count' => $count, 'percent' => round($count / $total * 100, 1)];
        }
        if ($otherCount > 0) {
            $result[] = ['name' => 'อื่นๆ', 'count' => $otherCount, 'percent' => round($otherCount / $total * 100, 1)];
        }

        return $result;
    }

    private function categories(): array
    {
        return [
            'Antibiotic'     => 'ยาปฏิชีวนะ',
            'DrugQuality'    => 'คุณภาพยา',
            'PatientSafety'  => 'ความปลอดภัย',
            'ChronicDisease' => 'โรคเรื้อรัง',
        ];
    }
}
