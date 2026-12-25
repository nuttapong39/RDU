<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/**
 * "Systemically very unwell". The criteria document gives no figures; these are proposed in
 * docs/plans/kpi04-criteria-assessment.md (★) and wait for a doctor's approval with the rest.
 */
final class SevereIllness
{
    private const LOWEST_SPO2 = 95;
    private const LOWEST_BPS  = 90;   // from 15 years; a child's normal pressure is lower

    public static function finding(VisitNote $note): Finding
    {
        $label = 'อาการหนักทั้งระบบ';
        $signs = array_filter([
            $note->spo2 !== null && $note->spo2 < self::LOWEST_SPO2 ? 'SpO₂ '.$note->spo2.'%' : null,
            $note->rr !== null && $note->rr >= self::fastBreathing($note->ageDays) ? 'หายใจ '.$note->rr.'/นาที' : null,
            $note->bps !== null && $note->bps < self::LOWEST_BPS && ($note->age() ?? 15) >= 15 ? 'ความดันตัวบน '.$note->bps : null,
        ]);

        // "ซึม" also means seeping (น้ำซึม) and is half of ซึมเศร้า
        $drowsy = NoteReader::look(
            $note->everything(),
            '/(?<!น้ำ)(?<!เหลือง)(?<!ขุ่น)(?<!ๆ)(?<!เลือด)(?<!charge)(?<!charge )ซึม(?!เศร้า|ออก|ติด)|สับสน|\bdrows\w*|\bconfus\w*|\blethar\w*/iu'
        );
        if ($drowsy['state'] === Finding::YES) {
            $signs[] = $drowsy['evidence'];
        }
        if ($signs !== []) {
            return new Finding($label, Finding::YES, implode(' · ', $signs));
        }

        $taken = array_filter([
            $note->temperature !== null ? 'ไข้ '.$note->temperature.'°C' : null,
            $note->rr !== null ? 'หายใจ '.$note->rr.'/นาที' : null,
            $note->spo2 !== null ? 'SpO₂ '.$note->spo2.'%' : null,
            $note->bps !== null ? 'ความดันตัวบน '.$note->bps : null,
        ]);

        // One normal reading does not say the others were normal. A missing SpO₂ alone does not stop a conclusion (it is often
        // not measured in a patient who looks well), but it is said.
        $needed  = [$note->rr, ...(($note->age() ?? 15) >= 15 ? [$note->bps] : [])];
        $untaken = array_keys(array_filter(['การหายใจ' => $note->rr, 'ความดัน' => $note->bps, 'SpO₂' => $note->spo2], fn (?float $v) => $v === null));
        $said    = implode(' · ', $taken).($untaken === [] ? '' : ' · ไม่ได้บันทึก '.implode(' ', $untaken));

        return match (true) {
            $taken === []                  => new Finding($label, Finding::MISSING),
            in_array(null, $needed, true)  => new Finding($label, Finding::UNCLEAR, $said),
            default                        => new Finding($label, Finding::NO, $said),
        };
    }

    /** The result where severe illness is the only thing left to settle. @return array{string, string, string} result, summary, reason */
    public static function cannotTell(): array
    {
        return [Assessment::INSUFFICIENT, 'บันทึกสัญญาณชีพไม่ครบ', 'บันทึกสัญญาณชีพไม่ครบ จึงบอกไม่ได้ว่าอาการหนักหรือไม่'];
    }

    /** Breaths a minute that count as fast at this age. */
    private static function fastBreathing(?int $ageDays): int
    {
        return match (true) {
            $ageDays === null        => 30,
            $ageDays < 61            => 60,
            $ageDays < 365           => 50,
            $ageDays < 5 * 365.25    => 40,
            default                  => 30,
        };
    }
}
