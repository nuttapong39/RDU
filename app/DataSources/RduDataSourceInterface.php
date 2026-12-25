<?php

namespace App\DataSources;

use Illuminate\Support\Collection;

interface RduDataSourceInterface
{
    public function getNumerator(string $kpiCode, int $year, int $month): int;

    public function getDenominator(string $kpiCode, int $year, int $month): int;

    public function getDetails(string $kpiCode, int $year, int $month): Collection;

    public function getNumeratorBetween(string $kpiCode, string $startDate, string $endDate): int;

    public function getDenominatorBetween(string $kpiCode, string $startDate, string $endDate): int;

    public function getDetailsBetween(string $kpiCode, string $startDate, string $endDate): Collection;

    /**
     * ICD-10 code descriptions — not tied to any specific KPI. Returns
     * [code => ['name' => english, 'tname' => thai]] for whichever of the requested codes exist.
     */
    public function getIcd10Descriptions(array $codes): array;

    /**
     * Drug names — not tied to any specific KPI. Returns
     * [icode => ['name' => …, 'strength' => …, 'units' => …]] for whichever of the requested icodes exist.
     */
    public function getDrugDescriptions(array $icodes): array;

    /**
     * Every drug in HOSxP's `drugitems`, for the drug code settings page (read-only list to pick icodes from).
     * Returns list of ['icode','name','strength','units','dosageform','generic_name','trade_name','drugcategory',
     * 'therapeuticgroup','antibiotic','active'] — catalogue columns only, nothing about patients.
     */
    public function getDrugCatalog(): array;

    /**
     * Lab items matching a search term (code or name), at most `$limit` — for choosing the eGFR lab item.
     * Returns list of ['code','name','unit'].
     */
    public function searchLabItems(string $term, int $limit = 30): array;

    /** Whether this exact lab item code exists in HOSxP lab_items (a search is capped, so it cannot answer this). */
    public function labItemExists(string $code): bool;

    /**
     * Everything about one visit for the case detail window (patient, allergies, history, exam, diagnoses, drugs).
     * A part that cannot be read is null; a visit HOSxP does not know is []. See App\Queries\VisitDetailQuery.
     */
    public function getVisitDetail(string $vn): array;

    /**
     * What was recorded at many visits, for judging cases against a KPI's criteria. [] when the visits cannot be read;
     * otherwise ['visits' => [vn => …], 'unreadable' => [parts]]. See App\Queries\VisitNotesQuery.
     *
     * @param  list<string>  $vns
     */
    public function getVisitNotes(array $vns): array;
}
