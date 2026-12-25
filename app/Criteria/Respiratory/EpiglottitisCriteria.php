<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\VisitNote;

/** Group 10: epiglottitis, an emergency that always needs an antibiotic, by injection. */
final class EpiglottitisCriteria implements DiseaseCriteria
{
    public const RULE = 'เข้าเกณฑ์ทุกราย ต้องดูแลทางเดินหายใจหรือส่งต่อ';

    public function assess(VisitNote $note): Assessment
    {
        $given    = $note->antibiotics();
        $injected = array_filter($given, fn (array $d) => preg_match('/vial|amp|\binj/i', $d['name'].' '.$d['units']) === 1);

        return new Assessment(Assessment::MEETS, 'ภาวะฉุกเฉิน', 'ฝาปิดกล่องเสียงอักเสบเป็นภาวะฉุกเฉินที่ต้องให้ยาปฏิชีวนะ', rule: self::RULE,
            flags: $given !== [] && $injected === [] ? [['kind' => 'warning', 'text' => 'ได้แต่ยากิน ให้ตรวจว่าลงรหัสผิดหรือไม่']] : []);
    }
}
