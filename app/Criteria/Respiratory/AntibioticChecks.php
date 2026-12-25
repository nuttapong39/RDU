<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** What the choice of drug and the number of days say, beside the result and never changing it. Names, never drug codes. */
final class AntibioticChecks
{
    public const MACROLIDE = '/(?:roxi|azi|ery|clari)thro/i';

    private const PENICILLIN = '/cillin|augment|clavul|unasyn/i';
    private const BROAD      = '/floxacin|ceftriaxone|cefotaxime|ceftazidime|cefixime|cefdinir|cefditoren|cefpodoxime|ceftibuten/i';

    /** Days either way that are let pass. */
    private const TOLERANCE = 1.0;

    /** @return list<array{kind: string, text: string}> */
    public static function flags(VisitNote $note, string $group): array
    {
        $flags = [];

        $macrolides = $note->antibioticsLike(self::MACROLIDE);
        if ($macrolides !== [] && $note->allergies !== null
            && preg_grep(self::PENICILLIN, $note->allergies) === []
            && NoteReader::look($note->everything(), BronchitisCriteria::PERTUSSIS)['state'] !== Finding::YES) {
            $flags[] = ['kind' => 'warning', 'text' => 'ใช้ '.$macrolides[0].' (macrolide) โดยไม่พบประวัติแพ้ penicillin'];
        }

        $broad = $note->antibioticsLike(self::BROAD);
        if ($broad !== [] && $group !== 'epiglottis') {
            $flags[] = ['kind' => 'warning', 'text' => 'ใช้ '.$broad[0].' ซึ่งเป็น quinolone หรือ cephalosporin รุ่นที่ 3'];
        }

        $days = self::daysFlag($note, $group);

        return $days === null ? $flags : [...$flags, $days];
    }

    /** @return ?array{kind: string, text: string} */
    private static function daysFlag(VisitNote $note, string $group): ?array
    {
        $given = $note->antibiotics();
        if ($given === []) {
            return null;
        }
        // with several antibiotics the one given longest is judged, by its own recommendation
        usort($given, fn (array $a, array $b) => (self::days($b) ?? -1) <=> (self::days($a) ?? -1));
        $days        = self::days($given[0]);
        [$min, $max] = self::recommended($note, $group, $given[0]['name']);
        $advice = match (true) {
            $min === null => 'เกณฑ์ไม่ได้กำหนดจำนวนวันของโรคนี้',
            $max === null => 'เกณฑ์แนะนำอย่างน้อย '.$min.' วัน',
            $min === $max => 'เกณฑ์แนะนำ '.$min.' วัน',
            default       => 'เกณฑ์แนะนำ '.$min.'–'.$max.' วัน',
        };
        if ($days === null) {
            return ['kind' => 'info', 'text' => 'จำนวนวันที่ได้ยา: คำนวณไม่ได้ · '.$advice];
        }

        $off = $min !== null && ($days < $min - self::TOLERANCE || ($max !== null && $days > $max + self::TOLERANCE));

        return ['kind' => $off ? 'warning' : 'info', 'text' => 'ได้ยา '.round($days, 1).' วัน · '.$advice];
    }

    /** @return array{?int, ?int} fewest and most days; no upper limit when the second is null */
    private static function recommended(VisitNote $note, string $group, string $drug): array
    {
        $age = $note->age();

        return match ($group) {
            'throat' => preg_match('/azithro/i', $drug) === 1 ? [5, 5] : [10, 10],
            'sinus'  => $age !== null && $age < 18 ? [10, null] : [5, 7],
            'ear'    => ($age !== null && $age < 2) || MiddleEarCriteria::severe($note) ? [10, 10] : [5, 7],
            default  => [null, null],
        };
    }

    /** Tablets given ÷ tablets a day. Null for a syrup, an injection, or directions that do not say. */
    private static function days(array $drug): ?float
    {
        $usage = (string) ($drug['usage'] ?? '');
        if (empty($drug['qty']) || preg_match('/ครั้งละ\s*(\d+(?:\.\d+)?|ครึ่ง)\s*(?:เม็ด|แค)(ครึ่ง)?/u', $usage, $dose) !== 1
            || preg_match('/วันละ\s*(\d+)/u', $usage, $times) !== 1) {
            return null;
        }
        $each  = ($dose[1] === 'ครึ่ง' ? 0.5 : (float) $dose[1]) + (isset($dose[2]) ? 0.5 : 0);
        $daily = $each * (int) $times[1];

        return $daily > 0 ? $drug['qty'] / $daily : null;
    }
}
