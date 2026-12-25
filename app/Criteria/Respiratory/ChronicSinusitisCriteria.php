<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** Group 3: chronic sinusitis, which needs an acute flare written down. */
final class ChronicSinusitisCriteria implements DiseaseCriteria
{
    public const RULE = 'เข้าเกณฑ์เมื่อมีบันทึกว่ากำเริบเฉียบพลัน';

    public function assess(VisitNote $note): Assessment
    {
        $flare   = NoteReader::look($note->everything(), '/กำเริบ|\bexacerbat\w*|\bacute\s+on\b/iu', '/หอบ|หืด|\bCOPD\b|\basthma/iu');
        $finding = new Finding('กำเริบเฉียบพลัน', $flare['state'], $flare['evidence']);

        return $finding->is(Finding::YES)
            ? new Assessment(Assessment::MEETS, 'กำเริบเฉียบพลัน', 'มีบันทึกว่าไซนัสอักเสบเรื้อรังกำเริบเฉียบพลัน', rule: self::RULE, findings: [$finding])
            : new Assessment(Assessment::INSUFFICIENT, 'ไม่ได้บันทึกว่ากำเริบ', 'ไม่พบบันทึกว่ากำเริบเฉียบพลัน จึงยังสรุปไม่ได้', rule: self::RULE, findings: [$finding]);
    }
}
