<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** Group 9: bronchiolitis, where an antibiotic is for a bacterial infection found or suspected with it. */
final class BronchiolitisCriteria implements DiseaseCriteria
{
    public const RULE = 'เข้าเกณฑ์เมื่อบันทึกว่ามีหรือสงสัยการติดเชื้อแบคทีเรียร่วม';

    public function assess(VisitNote $note): Assessment
    {
        $said    = NoteReader::look($note->everything(), '/\bbacteria\w*|\bsecondary\s+infect\w*|ติดเชื้อแบคทีเรีย/iu');
        $finding = new Finding('มีหรือสงสัยการติดเชื้อแบคทีเรียร่วม', $said['state'], $said['evidence']);

        return $finding->is(Finding::YES)
            ? new Assessment(Assessment::MEETS, 'สงสัยติดเชื้อแบคทีเรียร่วม', 'มีบันทึกว่ามีหรือสงสัยการติดเชื้อแบคทีเรียร่วม', rule: self::RULE, findings: [$finding])
            : new Assessment(Assessment::NOT_MET, 'ไม่พบการติดเชื้อร่วม', 'หลอดลมฝอยอักเสบโดยไม่พบบันทึกการติดเชื้อแบคทีเรียร่วม', rule: self::RULE, findings: [$finding]);
    }
}
