<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** Group 8: influenza, where an antibiotic is for a bacterial infection on top of it. */
final class InfluenzaCriteria implements DiseaseCriteria
{
    public const RULE = 'เข้าเกณฑ์เมื่ออาการหนักตั้งแต่แรก หรือดีขึ้นแล้วทรุด';

    public function assess(VisitNote $note): Assessment
    {
        $severe = SevereIllness::finding($note);
        $again  = NoteReader::look($note->history(), SinusitisCriteria::WORSE_AGAIN);
        $worse  = new Finding('ดีขึ้นแล้วทรุด', $again['state'], $again['evidence']);

        [$result, $summary, $reason] = match (true) {
            $severe->is(Finding::YES)     => [Assessment::MEETS, 'อาการหนัก', 'อาการหนัก อาจมีการติดเชื้อแบคทีเรียร่วม'],
            $worse->is(Finding::YES)      => [Assessment::MEETS, 'ดีขึ้นแล้วทรุด', 'อาการดีขึ้นแล้วกลับทรุดลง อาจมีการติดเชื้อแบคทีเรียร่วม'],
            $severe->is(Finding::MISSING, Finding::UNCLEAR) => SevereIllness::cannotTell(),
            default                       => [Assessment::NOT_MET, 'ไม่พบการติดเชื้อร่วม', 'ไข้หวัดใหญ่โดยไม่พบข้อบ่งชี้ว่ามีการติดเชื้อแบคทีเรียร่วม'],
        };

        return new Assessment($result, $summary, $reason, rule: self::RULE, findings: [$severe, $worse]);
    }
}
