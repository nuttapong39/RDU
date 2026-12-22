<?php

namespace App\Queries;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Everything a pharmacist wants to see about ONE visit when a case is opened (CONTEXT.md: รายละเอียดเคส) — SELECT only,
 * on HOSxP's `rdu` connection, never tied to a KPI. Each part is read on its own: a part HOSxP will not give up (no
 * SELECT on the table yet, or a column this HOSxP version lacks) comes back as null and the others are still returned,
 * so one missing grant never blanks the whole window. Returns [] when the visit is not in HOSxP.
 *
 * @phpstan-type Visit array{patient: ?array, allergies: ?list<array>, history: ?array, exam: ?array, diagnoses: ?list<array>, drugs: ?list<array>}
 */
class VisitDetailQuery
{
    /** @return array{patient?: ?array, allergies?: ?array, history?: ?array, exam?: ?array, diagnoses?: ?array, drugs?: ?array} */
    public function get(string $vn): array
    {
        $visit = $this->read('visit', fn () => DB::connection('rdu')->selectOne('SELECT hn, vstdate FROM ovst WHERE vn = ?', [$vn]));
        if (! $visit) {
            return [];
        }

        return [
            'patient'   => $this->read('patient', fn () => $this->patient($vn)),
            'allergies' => $this->read('allergies', fn () => $this->allergies((string) $visit->hn)),
            'history'   => $this->read('history', fn () => $this->history($vn)),
            'exam'      => $this->read('exam', fn () => $this->exam($vn)),
            'diagnoses' => $this->read('diagnoses', fn () => $this->diagnoses($vn)),
            'drugs'     => $this->read('drugs', fn () => $this->drugs($vn)),
        ];
    }

    /** A part that cannot be read is null. Only the part and the SQLSTATE are logged: a message carries the SQL and its values. */
    private function read(string $part, callable $read): mixed
    {
        try {
            return $read();
        } catch (QueryException $e) {
            Log::warning('Visit detail part could not be read', ['part' => $part, 'sqlstate' => $e->getCode()]);

            return null;
        }
    }

    private function patient(string $vn): ?array
    {
        $row = DB::connection('rdu')->selectOne(
            'SELECT p.hn, p.pname, p.fname, p.lname, p.birthday, p.sex, o.vstdate,
                    pt.name AS pttype_name, kd.department, sp.name AS spclty_name
               FROM ovst o
               LEFT JOIN patient p ON p.hn = o.hn
               LEFT JOIN pttype pt ON pt.pttype = o.pttype
               LEFT JOIN kskdepartment kd ON kd.depcode = o.main_dep
               LEFT JOIN spclty sp ON sp.spclty = o.spclty
              WHERE o.vn = ?',
            [$vn]
        );
        if (! $row) {
            return null;
        }

        return [
            'hn'         => trim((string) $row->hn),
            'name'       => trim(preg_replace('/\s+/u', ' ', trim((string) $row->pname).' '.trim((string) $row->fname).' '.trim((string) $row->lname))),
            'age'        => $this->age($row->birthday, $row->vstdate),
            'sex'        => match (trim((string) $row->sex)) { '1' => 'ชาย', '2' => 'หญิง', default => null },
            'visit_date' => $row->vstdate ? substr((string) $row->vstdate, 0, 10) : null,
            'pttype'     => $this->text($row->pttype_name),
            'department' => $this->text($row->department) ?? $this->text($row->spclty_name),
        ];
    }

    /** @return list<array{agent: string, symptom: ?string}> */
    private function allergies(string $hn): array
    {
        $rows = DB::connection('rdu')->select(
            "SELECT agent, symptom FROM opd_allergy
              WHERE hn = ? AND (allergy_cancel_status IS NULL OR allergy_cancel_status <> 'Y')
              ORDER BY display_order, begin_date",
            [$hn]
        );

        return array_values(array_filter(array_map(fn ($r) => [
            'agent'   => trim((string) $r->agent),
            'symptom' => $this->text($r->symptom),
        ], $rows), fn (array $a) => $a['agent'] !== ''));
    }

    /** @return array{cc: ?string, hpi: ?string} */
    private function history(string $vn): array
    {
        $row = DB::connection('rdu')->selectOne(
            "SELECT (SELECT string_agg(cc, ', ') FROM opdscreen_cc_list WHERE vn = ?) AS cc,
                    (SELECT string_agg(hpi_text, ', ') FROM patient_history_hpi WHERE vn = ?) AS hpi",
            [$vn, $vn]
        );

        return ['cc' => $this->text($row->cc ?? null), 'hpi' => $this->text($row->hpi ?? null)];
    }

    /** Vital signs, the physical examination and the past history, from the visit's screening record. */
    private function exam(string $vn): ?array
    {
        $row = DB::connection('rdu')->selectOne(
            'SELECT pmh, bps, bpd, pulse, rr, temperature, bw, height, bmi, spo2, pe FROM opdscreen WHERE vn = ? LIMIT 1',
            [$vn]
        );
        if (! $row) {
            return null;
        }

        // 35.789 is not a reading; and 0 is what HOSxP stores when a vital sign was not taken (BP 0/0)
        $number = fn ($v) => $v === null || $v === '' || (float) $v <= 0 ? null : round((float) $v, 1) + 0;

        return [
            'pmh' => $this->text($row->pmh), 'pe' => $this->text($row->pe),
            'bps' => $number($row->bps), 'bpd' => $number($row->bpd), 'pulse' => $number($row->pulse), 'rr' => $number($row->rr),
            'temperature' => $number($row->temperature), 'bw' => $number($row->bw), 'height' => $number($row->height),
            'bmi' => $number($row->bmi), 'spo2' => $number($row->spo2),
        ];
    }

    /** @return list<array{code: string, name: ?string, principal: bool}> */
    private function diagnoses(string $vn): array
    {
        $rows = DB::connection('rdu')->select(
            "SELECT od.icd10, od.diagtype, COALESCE(NULLIF(TRIM(i.tname), ''), i.name) AS name
               FROM ovstdiag od LEFT JOIN icd101 i ON i.code = od.icd10
              WHERE od.vn = ? ORDER BY od.diagtype, od.icd10",
            [$vn]
        );

        $principalSeen = false;
        $out = [];
        foreach ($rows as $r) {
            $isPrincipal = ! $principalSeen && trim((string) $r->diagtype) === '1';
            $principalSeen = $principalSeen || $isPrincipal;
            $out[] = ['code' => trim((string) $r->icd10), 'name' => $this->text($r->name), 'principal' => $isPrincipal];
        }

        return $out;
    }

    /** Every drug dispensed at the visit; how to take it is read apart, so a missing `drugusage` grant only costs that column. */
    private function drugs(string $vn): array
    {
        $rows = DB::connection('rdu')->select(
            'SELECT r.icode, d.name, d.strength, d.units, r.qty, r.drugusage
               FROM opitemrece r JOIN drugitems d ON d.icode = r.icode
              WHERE r.vn = ? ORDER BY d.name',
            [$vn]
        );

        $usage = $this->read('drug usage', fn () => $this->usages(array_values(array_unique(array_filter(array_map(fn ($r) => trim((string) $r->drugusage), $rows)))))) ?? [];

        return array_map(fn ($r) => [
            'icode'    => trim((string) $r->icode),
            'name'     => trim((string) $r->name),
            'strength' => $this->text($r->strength),
            'units'    => $this->text($r->units),
            'qty'      => $r->qty === null ? null : (float) $r->qty + 0,
            'usage'    => $usage[trim((string) $r->drugusage)] ?? null,
        ], $rows);
    }

    /** @return array<string, string> drugusage code => how to take it */
    private function usages(array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        $rows = DB::connection('rdu')->select(
            'SELECT drugusage, name1, name2, name3 FROM drugusage WHERE drugusage IN ('.implode(',', array_fill(0, count($codes), '?')).')',
            $codes
        );

        $map = [];
        foreach ($rows as $r) {
            $text = trim(implode(' ', array_filter([trim((string) $r->name1), trim((string) $r->name2), trim((string) $r->name3)], fn ($s) => $s !== '')));
            if ($text !== '') {
                $map[trim((string) $r->drugusage)] = $text;
            }
        }

        return $map;
    }

    private function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /** Age on the day of the visit, in the largest unit that is not zero: "34 ปี", "8 เดือน", "12 วัน". */
    private function age(mixed $birthday, mixed $visitDate): ?string
    {
        if (! $birthday || ! $visitDate) {
            return null;
        }

        try {
            $diff = Carbon::parse($birthday)->diff(Carbon::parse($visitDate));
        } catch (\Throwable) {
            return null;
        }
        if ($diff->invert) {
            return null;
        }

        return match (true) {
            $diff->y > 0 => $diff->y.' ปี',
            $diff->m > 0 => $diff->m.' เดือน',
            default      => $diff->d.' วัน',
        };
    }
}
