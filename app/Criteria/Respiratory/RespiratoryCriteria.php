<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\VisitNote;

/**
 * KPI04's criteria (docs/plans/kpi04-criteria-assessment.md): what the system proposes for a visit that got an antibiotic
 * for an upper respiratory infection. Another reason for the antibiotic is looked for first, because the KPI takes a
 * diagnosis from any position; then every disease group the visit is coded with; then who should be seen by a doctor.
 */
final class RespiratoryCriteria
{
    /** key => [label, ICD-10 codes the criteria name] */
    public const GROUPS = [
        'throat'        => ['คออักเสบ ทอนซิลอักเสบ', ['J020', 'J028', 'J029', 'J030', 'J038', 'J039']],
        'sinus'         => ['ไซนัสอักเสบเฉียบพลัน', ['J010', 'J011', 'J012', 'J013', 'J014', 'J018', 'J019']],
        'sinus_chronic' => ['ไซนัสอักเสบเรื้อรัง', ['J329']],
        'ear'           => ['หูชั้นกลางอักเสบเฉียบพลัน', ['H660', 'H664', 'H669', 'B053']],
        'ear_fluid'     => ['หูชั้นกลางมีน้ำขัง', ['H650', 'H651', 'H659']],
        'lung'          => ['หลอดลมอักเสบเฉียบพลัน', ['J200', 'J201', 'J202', 'J203', 'J204', 'J205', 'J206', 'J207', 'J208', 'J209']],
        'cold'          => ['หวัด กล่องเสียงอักเสบ ครูป', ['J00', 'J040', 'J041', 'J042', 'J050', 'J060', 'J068', 'J069']],
        'flu'           => ['ไข้หวัดใหญ่', ['J101', 'J111']],
        'bronchiole'    => ['หลอดลมฝอยอักเสบ', ['J210', 'J218', 'J219']],
        'epiglottis'    => ['ฝาปิดกล่องเสียงอักเสบ', ['J051']],
    ];

    /** Illness at the same visit that needs an antibiotic of its own (★ in the plan: for a doctor to confirm). */
    private const OTHER_INDICATIONS = ['J13', 'J14', 'J15', 'J16', 'J17', 'J18', 'N10', 'N30', 'N390', 'A46', 'L01', 'L02', 'L03', 'L04', 'L08', 'J36', 'K047'];

    /** Which result wins when a visit has several disease groups. */
    private const WINS = [Assessment::MEETS, Assessment::INSUFFICIENT, Assessment::BORDERLINE, Assessment::NOT_MET];

    public function assess(VisitNote $note): Assessment
    {
        if ($note->drugs !== null && $note->antibiotics() === []) {
            return new Assessment(Assessment::NOT_ASSESSED, 'ไม่ใช่ยาปฏิชีวนะชนิดกิน/ฉีด', 'ยาที่ทำให้เป็นเคสนี้เป็นยาหยอด ยาทา หรือไม่ใช่ยาปฏิชีวนะ จึงไม่ประเมินตามเกณฑ์');
        }

        $assessed = $this->byGroup($note);
        $others   = $note->dxLike(...self::OTHER_INDICATIONS);
        if ($others !== []) {
            return new Assessment(Assessment::MEETS, 'มีข้อบ่งใช้อื่น', 'มีโรคอื่นใน visit เดียวกันที่ต้องใช้ยาปฏิชีวนะ: '.implode(', ', $others),
                // the drug may be the right one for the other illness, so it is not judged here
                flags: $this->whoFlags($note), others: $assessed);
        }
        if ($assessed === []) {
            return new Assessment(Assessment::NOT_ASSESSED, 'ไม่มีเกณฑ์สำหรับรหัสนี้', 'รหัสโรคของเคสนี้ไม่อยู่ในเกณฑ์');
        }

        $decided = array_shift($assessed);

        return $this->forTheDoctor($decided, $note)->with(['others' => $assessed]);
    }

    /** @return list<Assessment> one for each disease group of the visit, the deciding one first */
    private function byGroup(VisitNote $note): array
    {
        $assessed = [];
        foreach (self::GROUPS as $group => [, $codes]) {
            if (array_intersect($note->dx, $codes) !== []) {
                $assessed[] = $this->criteria($group)->assess($note)->with(['group' => $group]);
            }
        }
        usort($assessed, fn (Assessment $a, Assessment $b) => array_search($a->result, self::WINS, true) <=> array_search($b->result, self::WINS, true));

        return $assessed;
    }

    private function criteria(string $group): DiseaseCriteria
    {
        return match ($group) {
            'throat'        => new PharyngitisCriteria,
            'sinus'         => new SinusitisCriteria,
            'sinus_chronic' => new ChronicSinusitisCriteria,
            'ear'           => new MiddleEarCriteria,
            'ear_fluid'     => new MiddleEarCriteria(effusion: true),
            'lung'          => new BronchitisCriteria,
            'cold'          => new ColdCriteria,
            'flu'           => new InfluenzaCriteria,
            'bronchiole'    => new BronchiolitisCriteria,
            'epiglottis'    => new EpiglottitisCriteria,
        };
    }

    /** What is said about the patient: at risk or not, and back for an appointment. @return list<array{kind: string, text: string}> */
    private function whoFlags(VisitNote $note): array
    {
        $risks = RiskGroup::reasons($note);
        $flags = [match (true) {
            $risks !== []          => ['kind' => 'risk', 'text' => 'กลุ่มเสี่ยง: '.implode(', ', $risks)],
            $note->pastDx === null => ['kind' => 'info', 'text' => 'กลุ่มเสี่ยง: ตรวจไม่ครบ เพราะอ่านรหัสโรคย้อนหลังไม่ได้'],
            default                => ['kind' => 'no_risk', 'text' => 'กลุ่มเสี่ยง: ไม่พบ'],
        }];
        if (RiskGroup::followUp($note)) {
            $flags[] = ['kind' => 'risk', 'text' => 'มาตามนัด: อาจเป็นการให้ยาต่อเนื่องจากครั้งก่อน'];
        }

        return $flags;
    }

    /** Adds who the patient is and what the drug says; "does not meet" becomes borderline for a patient at risk or a follow-up. */
    private function forTheDoctor(Assessment $a, VisitNote $note): Assessment
    {
        $risks    = RiskGroup::reasons($note);
        $followUp = RiskGroup::followUp($note);

        $flags = [...$a->flags, ...AntibioticChecks::flags($note, (string) $a->group), ...$this->whoFlags($note)];

        $why = array_filter([$risks !== [] ? 'กลุ่มเสี่ยง' : null, $followUp ? 'มาตามนัด' : null]);
        if ($a->result !== Assessment::NOT_MET || $why === []) {
            return $a->with(['flags' => $flags]);
        }

        return $a->with([
            'result'  => Assessment::BORDERLINE,
            'summary' => $a->summary.' · '.implode(' · ', $why),
            'reason'  => $a->reason.' แต่เป็น'.implode('และ', array_map(fn ($w) => $w === 'มาตามนัด' ? 'ผู้ป่วยที่มาตามนัด' : $w, $why)).' จึงควรให้แพทย์ทบทวน',
            'flags'   => $flags,
        ]);
    }
}
