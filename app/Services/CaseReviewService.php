<?php

namespace App\Services;

use App\Models\RduIndicator;
use Illuminate\Support\Collection;

/**
 * The cases a KPI asks a pharmacist to look at (CONTEXT.md: เคสที่ต้องทบทวน), read from the same case-level rows the
 * KPI page uses, so the list and the KPI figure can never disagree.
 *
 * One rule for every KPI, from RduIndicator::receivingDrugIsGood(): where getting the KPI's drug is the bad outcome
 * the cases are the ones that got it (KPI04; and KPI03, whose numerator is the cases WITHOUT it); where it is the good
 * outcome (KPI08) they are the ones that did not. What is passed on is HN, date, diagnoses, drugs and the attending
 * doctor under the stable alias (ADR 0002) — never the patient's name.
 */
class CaseReviewService
{
    public function __construct(
        private RduQueryService $queryService,
        private DoctorAliasService $aliases,
    ) {}

    /**
     * @return Collection<int, array{key: string, hn: string, date: ?string, dx: list<string>, drugs: list<string>, doctor: ?string, doctor_real: ?string, inpatient: bool, egfr: ?array{value: float, date: ?string}}>
     */
    public function cases(RduIndicator $indicator, int $year, int $month, ?int $quarter = null): Collection
    {
        $rows = $quarter
            ? $this->queryService->getDetailsForQuarter($indicator->code, $year, $quarter)
            : $this->queryService->getDetails($indicator->code, $year, $month);

        $wantDrug = ! $indicator->receivingDrugIsGood();

        return $rows
            ->filter(fn (array $row) => $wantDrug === $this->gotDrug($row))
            ->map(fn (array $row) => $this->shape($row))
            ->filter(fn (array $case) => $case['key'] !== '')
            ->values();
    }

    private function gotDrug(array $row): bool
    {
        return trim((string) ($row['drugitems_name'] ?? '')) !== '';
    }

    /** @return array{key: string, hn: string, date: ?string, dx: list<string>, drugs: list<string>, doctor: ?string, doctor_real: ?string, inpatient: bool, egfr: ?array{value: float, date: ?string}} */
    private function shape(array $row): array
    {
        $doctorCode = $row['attending_doctor_code'] ?? $row['doctor_code'] ?? null;
        $doctorName = $row['attending_doctor'] ?? $row['doctor'] ?? null;
        $hasDoctor  = $doctorCode !== null && $doctorCode !== '';

        return [
            'key'         => (string) (($row['VN'] ?? null) ?: ($row['AN'] ?? '')),
            'hn'          => (string) ($row['HN'] ?? ''),
            'date'        => ($row['vstdate'] ?? $row['dchdate'] ?? null) ? substr((string) ($row['vstdate'] ?? $row['dchdate']), 0, 10) : null,
            'dx'          => $this->split($row['dx'] ?? '', ','),
            'drugs'       => $this->split($row['drugitems_name'] ?? '', ';'),
            'doctor'      => $hasDoctor ? $this->aliases->aliasFor((string) $doctorCode) : null,
            'doctor_real' => $hasDoctor ? ($doctorName !== null && $doctorName !== '' ? (string) $doctorName : null) : null,
            // An admission (AN, KPI03) has no OPD screening record; its window is not offered.
            'inpatient'   => empty($row['VN']) && ! empty($row['AN']),
            // Only the KPI that decides on a kidney result (KPI10) carries one on its rows.
            'egfr'        => isset($row['egfr']) && $row['egfr'] !== '' ? ['value' => (float) $row['egfr'], 'date' => ($row['egfr_date'] ?? null) ? substr((string) $row['egfr_date'], 0, 10) : null] : null,
        ];
    }

    /** @return list<string> */
    private function split(?string $text, string $separator): array
    {
        return array_values(array_filter(array_map('trim', explode($separator, (string) $text)), fn ($s) => $s !== ''));
    }
}
