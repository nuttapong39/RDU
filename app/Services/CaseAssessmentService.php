<?php

namespace App\Services;

use App\Criteria\Assessment;
use App\Criteria\Respiratory\RespiratoryCriteria;
use App\Criteria\VisitNote;
use App\Models\RduIndicator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use LogicException;

/**
 * What the KPI's criteria say about its cases (CONTEXT.md: ผลประเมินตามเกณฑ์), worked out from HOSxP each time a page is
 * opened and kept nowhere (docs/adr/0010). The list and the window of a case both come through here, so they agree.
 */
class CaseAssessmentService
{
    public function __construct(
        private RduQueryService $queryService,
        private CaseDetailService $details,
        private DrugCodeSetChecker $checker,
    ) {}

    public function hasCriteria(RduIndicator $indicator): bool
    {
        return config("rdu.criteria.{$indicator->code}") !== null;
    }

    /** The day (YYYY-MM-DD) a doctor or the RDU committee approved the criteria; null while they are a draft, and when what was set is no date. */
    public function approvedOn(RduIndicator $indicator): ?string
    {
        $day = trim((string) config("rdu.criteria.{$indicator->code}.approved_on"));

        return CarbonImmutable::canBeCreatedFromFormat($day, 'Y-m-d') ? $day : null;
    }

    /**
     * @param  Collection<int, array{key: string, dx: list<string>}>  $cases  of CaseReviewService::cases()
     * @return array{results: array<string, Assessment>, unreadable: list<string>}  a result for every case, by its key;
     *         `unreadable` names the parts of the notes HOSxP would not give
     */
    public function assess(RduIndicator $indicator, Collection $cases): array
    {
        $notes    = $this->queryService->getVisitNotes($cases->pluck('key')->all());
        $criteria = $this->criteriaOf($indicator);
        $codes    = array_flip($this->details->kpiIcodes($indicator->code));

        $results = [];
        foreach ($cases as $case) {
            $visit = $notes['visits'][$case['key']] ?? null;
            $results[$case['key']] = $visit === null
                ? new Assessment(Assessment::UNREADABLE, 'อ่านบันทึกไม่ได้', 'อ่านบันทึกของแพทย์จาก HOSxP ไม่ได้ จึงประเมินไม่ได้')
                : $criteria->assess(VisitNote::fromArray(['dx' => $visit['dx'] ?? $case['dx'], 'drugs' => $this->markAntibiotics($visit['drugs'], $codes)] + $visit));
        }

        return ['results' => $results, 'unreadable' => $notes['unreadable'] ?? []];
    }

    /**
     * The cases as the list shows them: what most needs a look first, narrowed to a result or a disease group when one is
     * chosen. The counts follow the group, not the result. A filter that is not known, or that cannot work because the notes
     * could not be read, is ignored, so no case is hidden by it.
     *
     * @param  Collection<int, array<string, mixed>>  $cases
     * @param  mixed  $result  as it came from the address
     * @param  mixed  $group  as it came from the address
     * @return array{cases: Collection<int, array<string, mixed>>, results: array<string, Assessment>, unreadable: list<string>, failed: bool, counts: array<string, int>, groups: array<string, int>, result: ?string, group: ?string, approvedOn: ?string}
     */
    public function sorted(RduIndicator $indicator, Collection $cases, mixed $result, mixed $group): array
    {
        ['results' => $results, 'unreadable' => $unreadable] = $this->assess($indicator, $cases);
        $resultOf = fn (array $case): string => $results[$case['key']]->result;
        $failed   = $cases->isNotEmpty() && $cases->every(fn (array $case) => $resultOf($case) === Assessment::UNREADABLE);

        $result = ! $failed && is_string($result) && isset(Assessment::LABELS[$result]) ? $result : null;
        $group  = ! $failed && is_string($group) && isset(RespiratoryCriteria::GROUPS[$group]) ? $group : null;

        $ofGroup    = $cases->filter(fn (array $case) => $group === null || in_array($group, $results[$case['key']]->groups(), true));
        $counts     = $ofGroup->countBy($resultOf);
        $groupSizes = collect($results)->flatMap(fn (Assessment $a) => $a->groups())->countBy()->all();
        $order      = array_flip(array_keys(Assessment::LABELS));

        return [
            'cases'      => $ofGroup
                ->filter(fn (array $case) => $result === null || $resultOf($case) === $result)
                ->sort(fn (array $a, array $b) => [$order[$resultOf($a)], $a['date']] <=> [$order[$resultOf($b)], $b['date']])
                ->values(),
            'results'    => $results,
            'unreadable' => $unreadable,
            'failed'     => $failed,
            'counts'     => array_replace(array_fill_keys(array_keys(Assessment::LABELS), 0), $counts->all()),
            'groups'     => array_intersect_key(array_replace(RespiratoryCriteria::GROUPS, $groupSizes), $groupSizes),
            'result'     => $result,
            'group'      => $group,
            'approvedOn' => $this->approvedOn($indicator),
        ];
    }

    private function criteriaOf(RduIndicator $indicator): RespiratoryCriteria
    {
        return match ($indicator->code) {
            'KPI04' => new RespiratoryCriteria,
            default => throw new LogicException("No criteria are written for {$indicator->code}"),
        };
    }

    /**
     * Which drugs are the KPI's antibiotics (its drug code set, ADR 0004) and act on the whole body.
     *
     * @param  ?list<array<string, mixed>>  $drugs
     * @param  array<string, int>  $codes
     */
    private function markAntibiotics(?array $drugs, array $codes): ?array
    {
        return $drugs === null ? null : array_map(
            fn (array $drug) => $drug + ['antibiotic' => isset($codes[$drug['icode']]) && $this->checker->isSystemicAntibiotic($drug)],
            $drugs
        );
    }
}
