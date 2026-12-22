<?php

namespace App\Services;

use App\Models\RduIndicator;
use App\Support\DrugCodeSetRegistry;

/**
 * The visit behind one case to review (CONTEXT.md: รายละเอียดเคส), read from HOSxP when it is opened. It adds the one
 * thing HOSxP cannot say: which of the visit's drugs is the KPI's own — the drug that made this a case — taken from the
 * KPI's drug code sets (ADR 0004), so no icode is written here.
 */
class CaseDetailService
{
    public function __construct(
        private RduQueryService $queryService,
        private DrugCodeSetService $sets,
    ) {}

    /**
     * @return array{} | array{patient: ?array, allergies: ?array, history: ?array, exam: ?array, diagnoses: ?array, drugs: ?list<array>}
     *         [] when HOSxP does not know the visit; a part that could not be read is null
     */
    public function forVisit(RduIndicator $indicator, string $vn): array
    {
        $visit = $this->queryService->getVisitDetail($vn);
        if ($visit === []) {
            return [];
        }

        if (is_array($visit['drugs'] ?? null)) {
            $own = $this->kpiIcodes($indicator->code);
            $visit['drugs'] = array_map(fn (array $drug) => $drug + ['highlight' => in_array((string) ($drug['icode'] ?? ''), $own, true)], $visit['drugs']);
        }

        return $visit;
    }

    /** @return list<string> the icodes of every drug code set the KPI reads (lab item sets are not drugs) */
    private function kpiIcodes(string $kpiCode): array
    {
        $icodes = [];
        foreach (DrugCodeSetRegistry::forKpi($kpiCode) as $key) {
            if (DrugCodeSetRegistry::get($key)['kind'] === DrugCodeSetRegistry::KIND_DRUG) {
                $icodes = array_merge($icodes, $this->sets->codes($key));
            }
        }

        return array_values(array_unique($icodes));
    }
}
