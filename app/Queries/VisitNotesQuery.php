<?php

namespace App\Queries;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * What was recorded at many visits at once, for judging a KPI's cases against its criteria (CONTEXT.md:
 * ผลประเมินตามเกณฑ์) — SELECT only, on HOSxP's `rdu` connection. One set of queries for the whole list, never one per
 * case. Like VisitDetailQuery each part is read on its own, so one missing grant only blanks that part.
 */
class VisitNotesQuery
{
    /** Bound values per statement: well under PostgreSQL's 65,535. */
    private const CHUNK = 5000;

    /**
     * @param  list<string>  $vns
     * @return array{}|array{visits: array<string, array<string, mixed>>, unreadable: list<string>}
     *         [] when the visits themselves cannot be read; `unreadable` names, in Thai, the parts that could not be.
     *         A visit holds: age_days, age_years, dx, past_dx, cc, hpi, pmh, pe, temperature, rr, spo2, bps, admitted, allergies, drugs.
     *         A part that was not read is null.
     */
    public function get(array $vns): array
    {
        $visits     = [];
        $unreadable = [];
        foreach (array_chunk($vns, self::CHUNK) as $chunk) {
            $part = $this->chunk($chunk, $unreadable);
            if ($part === null) {
                return [];
            }
            $visits += $part;
        }

        return ['visits' => $visits, 'unreadable' => array_values(array_unique($unreadable))];
    }

    /**
     * @param  list<string>  $unreadable
     * @return ?array<string, array<string, mixed>>
     */
    private function chunk(array $vns, array &$unreadable): ?array
    {
        $in   = 'IN ('.implode(',', array_fill(0, count($vns), '?')).')';
        $read = function (string $part, string $sql) use ($vns, &$unreadable): ?array {
            try {
                return DB::connection('rdu')->select($sql, $vns);
            } catch (QueryException $e) {
                // The message carries the SQL and its values, so only the part and the SQLSTATE are logged.
                Log::warning('Visit notes part could not be read', ['part' => $part, 'sqlstate' => $e->getCode()]);
                $unreadable[] = $part;

                return null;
            }
        };

        $rows = $read('visit', "SELECT o.vn, o.vstdate, p.birthday FROM ovst o LEFT JOIN patient p ON p.hn = o.hn WHERE o.vn $in");
        if ($rows === null) {
            return null;
        }

        $exam = $read('ผลตรวจร่างกาย สัญญาณชีพ และโรคประจำตัว', "SELECT vn, pe, pmh, temperature, rr, spo2, bps FROM opdscreen WHERE vn $in");
        $cc   = $read('อาการสำคัญ', "SELECT vn, cc AS value FROM opdscreen_cc_list WHERE vn $in");
        $hpi  = $read('ประวัติปัจจุบัน', "SELECT vn, hpi_text AS value FROM patient_history_hpi WHERE vn $in");
        $dx   = $read('โรคของ visit', "SELECT vn, icd10 AS value FROM ovstdiag WHERE vn $in");
        $past = $read('โรคย้อนหลัง 12 เดือน', "SELECT DISTINCT o.vn, d.icd10 AS value FROM ovst o
              JOIN ovst earlier ON earlier.hn = o.hn AND earlier.vstdate BETWEEN o.vstdate - INTERVAL '12 months' AND o.vstdate
              JOIN ovstdiag d ON d.vn = earlier.vn WHERE o.vn $in");
        $admitted = $read('ประวัตินอนโรงพยาบาล', "SELECT DISTINCT o.vn, 1 AS value FROM ovst o
              JOIN ipt i ON i.hn = o.hn AND i.regdate >= o.vstdate - INTERVAL '12 months' AND i.regdate < o.vstdate WHERE o.vn $in");
        $allergies = $read('ประวัติแพ้ยา', "SELECT o.vn, a.agent AS value FROM ovst o JOIN opd_allergy a ON a.hn = o.hn
             WHERE o.vn $in AND (a.allergy_cancel_status IS NULL OR a.allergy_cancel_status <> 'Y')");
        // Summed, so a drug given and then taken back is not a drug given
        $drugs = $read('ยา', "SELECT r.vn, r.icode, r.drugusage, d.name, d.strength, d.units, d.dosageform, d.generic_name, d.drugcategory, d.therapeuticgroup, SUM(r.qty) AS qty
              FROM opitemrece r JOIN drugitems d ON d.icode = r.icode WHERE r.vn $in
             GROUP BY r.vn, r.icode, r.drugusage, d.name, d.strength, d.units, d.dosageform, d.generic_name, d.drugcategory, d.therapeuticgroup
            HAVING SUM(r.qty) > 0");
        $usage = $drugs === null ? null : $read('วิธีใช้ยา', "SELECT DISTINCT u.drugusage, u.name1, u.name2, u.name3 FROM opitemrece r JOIN drugusage u ON u.drugusage = r.drugusage WHERE r.vn $in");

        $examOf  = collect($exam ?? [])->keyBy('vn');
        $usageOf = collect($usage ?? [])->mapWithKeys(fn ($u) => [trim((string) $u->drugusage) => trim("{$u->name1} {$u->name2} {$u->name3}")]);
        $listOf  = fn (?array $rows) => $rows === null ? null : collect($rows)->groupBy('vn')->map(fn ($g) => $g->pluck('value')->map(fn ($v) => trim((string) $v))->filter()->values()->all());
        [$ccOf, $hpiOf, $dxOf, $pastOf, $admittedOf, $allergiesOf] = array_map($listOf, [$cc, $hpi, $dx, $past, $admitted, $allergies]);
        $drugsOf = $drugs === null ? null : collect($drugs)->groupBy('vn');

        $visits = [];
        foreach ($rows as $row) {
            $vn = (string) $row->vn;
            $e  = $examOf->get($vn);
            $visits[$vn] = $this->age($row->birthday, $row->vstdate) + [
                'dx'          => $dxOf === null ? null : $dxOf->get($vn, []),
                'past_dx'     => $pastOf === null ? null : $pastOf->get($vn, []),
                'cc'          => $this->text(implode(', ', $ccOf?->get($vn, []) ?? [])),
                'hpi'         => $this->text(implode(', ', $hpiOf?->get($vn, []) ?? [])),
                'pmh'         => $this->text($e->pmh ?? null),
                'pe'          => $this->text($e->pe ?? null),
                'temperature' => $e->temperature ?? null,
                'rr'          => $e->rr ?? null,
                'spo2'        => $e->spo2 ?? null,
                'bps'         => $e->bps ?? null,
                'admitted'    => $admittedOf === null ? null : $admittedOf->has($vn),
                'allergies'   => $allergiesOf === null ? null : $allergiesOf->get($vn, []),
                'drugs'       => $drugsOf === null ? null : $drugsOf->get($vn, collect())->map(fn ($d) => [
                    'icode' => trim((string) $d->icode), 'name' => trim((string) $d->name), 'strength' => trim((string) $d->strength), 'units' => trim((string) $d->units),
                    'dosageform' => trim((string) $d->dosageform), 'generic_name' => trim((string) $d->generic_name),
                    'drugcategory' => trim((string) $d->drugcategory), 'therapeuticgroup' => trim((string) $d->therapeuticgroup),
                    'qty' => (float) $d->qty, 'usage' => $usageOf->get(trim((string) $d->drugusage)),
                ])->values()->all(),
            ];
        }

        return $visits;
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /** @return array{age_days: ?int, age_years: ?int} */
    private function age(mixed $birthday, mixed $visitDate): array
    {
        $unknown = ['age_days' => null, 'age_years' => null];
        if (! $birthday || ! $visitDate) {
            return $unknown;
        }
        try {
            $diff = Carbon::parse($birthday)->startOfDay()->diff(Carbon::parse($visitDate)->startOfDay());
        } catch (\Throwable) {
            return $unknown;
        }

        return $diff->invert ? $unknown : ['age_days' => (int) $diff->days, 'age_years' => $diff->y];
    }
}
