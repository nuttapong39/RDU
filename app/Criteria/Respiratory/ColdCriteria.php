<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\VisitNote;

/** Group 7: colds, laryngitis, tracheitis, croup. An antibiotic only when the visit meets the throat, sinus or ear criteria. */
final class ColdCriteria implements DiseaseCriteria
{
    public const RULE = 'โดยทั่วไปไม่เข้าเกณฑ์ ยกเว้นผลตรวจเข้าเกณฑ์คออักเสบ ไซนัสอักเสบ หรือหูชั้นกลางอักเสบ';

    public function assess(VisitNote $note): Assessment
    {
        $findings = [];
        $met      = null;
        foreach (['คออักเสบ' => new PharyngitisCriteria, 'ไซนัสอักเสบ' => new SinusitisCriteria, 'หูชั้นกลางอักเสบ' => new MiddleEarCriteria] as $name => $criteria) {
            $a = $criteria->assess($note);
            $findings[] = new Finding('เข้าเกณฑ์'.$name, match ($a->result) {
                Assessment::MEETS        => Finding::YES,
                Assessment::INSUFFICIENT => $a->score === null ? Finding::MISSING : Finding::UNCLEAR,
                Assessment::BORDERLINE   => Finding::UNCLEAR,
                default                  => Finding::NO,
            }, $a->summary);
            $met ??= $a->result === Assessment::MEETS ? $name : null;
        }

        if ($met !== null) {
            return new Assessment(Assessment::MEETS, 'เข้าเกณฑ์'.$met, 'พบหลักฐานที่เข้าเกณฑ์'.$met, rule: self::RULE, findings: $findings);
        }

        // Tracheitis or croup with a high fever in a very ill child may be bacterial tracheitis
        if ($note->dxLike('J041', 'J050') !== [] && ($note->temperature ?? 0) >= 39.0 && SevereIllness::finding($note)->is(Finding::YES)) {
            return new Assessment(Assessment::BORDERLINE, 'ไข้สูงและอาการหนัก', 'ไข้สูงและอาการหนัก ควรให้แพทย์ทบทวน', rule: self::RULE, findings: [...$findings, SevereIllness::finding($note)],
                flags: [['kind' => 'warning', 'text' => 'อาจเป็นหลอดลมคออักเสบจากแบคทีเรีย ซึ่งต้องส่งต่อ']]);
        }

        return new Assessment(Assessment::NOT_MET, 'ไม่พบหลักฐานแบคทีเรีย', 'โรคนี้โดยทั่วไปไม่ต้องให้ยาปฏิชีวนะ และไม่พบหลักฐานการติดเชื้อแบคทีเรีย', rule: self::RULE, findings: $findings);
    }
}
