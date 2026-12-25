<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** Patients a doctor should look at again before "does not meet the criteria" is said of them. */
final class RiskGroup
{
    /** label => [ICD-10 beginnings, words in the underlying illnesses as typed] */
    private const RISKS = [
        'เบาหวาน'            => [['E10', 'E11', 'E12', 'E13', 'E14'], '/\bDM\b|เบาหวาน|\bdiabet\w*/iu'],
        'มะเร็ง'              => [['C'], '/มะเร็ง|\bcancer\b|\bCA\s+(?:breast|lung|colon|cervix|liver|prostate)/iu'],
        'โรคไตเรื้อรัง'       => [['N183', 'N184', 'N185', 'N19'], '/ไตวาย|\bESRD\b|\bCKD\s*(?:st\w*|gr\w*)?\.?\s*[345]/iu'],
        'ตับแข็ง'             => [['K703', 'K74'], '/ตับแข็ง|\bcirrhosis\b/iu'],
        'โรคเลือด'            => [['D55', 'D56', 'D57', 'D58', 'D59', 'D6', 'D70', 'D71', 'D72', 'D73', 'D74', 'D75', 'D76', 'D77'], '/ธาลัส|\bthalass?\w*/iu'],
        'ภูมิคุ้มกันบกพร่อง'   => [['B20', 'B21', 'B22', 'B23', 'B24', 'D8'], '/\bHIV\b|ภูมิคุ้มกันบกพร่อง|ยากดภูมิ|\bchemo\w*|เคมีบำบัด|\bimmunosup\w*/iu'],
    ];

    /** @return list<string> why this patient is at risk, with what it was read from; [] when nothing was found */
    public static function reasons(VisitNote $note): array
    {
        $reasons = [];
        if ($note->age() !== null && $note->age() < 2) {
            $reasons[] = 'อายุต่ำกว่า 2 ปี';
        }
        foreach (self::RISKS as $label => [$prefixes, $words]) {
            $codes = $note->pastDxLike(...$prefixes);
            if ($codes !== []) {
                $reasons[] = $label.' ('.implode(', ', array_slice($codes, 0, 3)).')';
            } elseif (NoteReader::look($note->underlying(), $words)['state'] === Finding::YES) {
                $reasons[] = $label.' (จากโรคประจำตัวที่บันทึก)';
            }
        }

        return $reasons;
    }

    public static function followUp(VisitNote $note): bool
    {
        return NoteReader::look($note->history(), '/ตาม\s?นัด|\bF\s?\/\s?U\b|\bfollow[\s-]?up\b/iu')['state'] === Finding::YES;
    }
}
