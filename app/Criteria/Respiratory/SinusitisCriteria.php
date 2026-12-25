<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** Group 2: acute sinusitis. Any one of three pictures: long, worse after better, or severe from the start. */
final class SinusitisCriteria implements DiseaseCriteria
{
    public const RULE = 'เข้าเกณฑ์เมื่อเข้าข้อใดข้อหนึ่งใน 3 ข้อ';

    /** Better, then worse again. */
    public const WORSE_AGAIN = '/ดีขึ้น[^,;\n]{0,12}(?:แล้ว|แต่)\s?(?:กลับ(?:มา)?\s?(?:เป็น|ทรุด|แย่|มี|ไข้|ไอ|ปวด)|ทรุด|แย่|เป็นอีก|มีไข้|ไข้(?!\s?ล[ดง]))[^\s,;]*|double\s*(?:sicken|worsen)\w*/iu';

    private const NOSE  = '/น้ำมูก|คัดจมูก|\brhinorr\w*|\bnasal\s+(?:congest|disch)\w*/iu';
    private const PUS   = '/น้ำมูก[^\s,;]{0,10}(?:เขียว|เหลือง|ข้น|หนอง)|หนอง[^\s,;]{0,6}จมูก|\bpurulent\b/iu';
    private const PAIN  = '/ปวด[^\s,;]{0,4}(?:โหนก|ใบหน้า|โพรงจมูก|ไซนัส)[^\s,;]*|\bfacial\s+pain|\btender\w*[^,;\n]{0,24}sinus|กดเจ็บ[^,;\n]{0,16}(?:ไซนัส|โหนก)/iu';

    public function assess(VisitNote $note): Assessment
    {
        $history  = $note->history();
        $length   = $note->duration('/จมูก|น้ำมูก|ไซนัส|โหนก|\bnasal|\brhinorr|\bsinus/iu');
        $days     = $length['days'] ?? null;
        $since    = 'เป็นมา '.($length['text'] ?? '');
        $nose     = NoteReader::look($history, self::NOSE);
        $hasNose  = in_array($nose['state'], [Finding::YES, Finding::UNCLEAR], true);
        $allergic = $note->dxLike('J30') !== [];

        $long = match (true) {
            $days === null        => new Finding('นานเกิน 10 วัน', Finding::MISSING),
            $days <= 10           => new Finding('นานเกิน 10 วัน', Finding::NO, $since),
            ! $hasNose            => new Finding('นานเกิน 10 วัน', Finding::UNCLEAR, $since.' แต่ไม่มีน้ำมูกหรือคัดจมูกสนับสนุน'),
            $allergic             => new Finding('นานเกิน 10 วัน', Finding::UNCLEAR, $since.' แต่มีโรคภูมิแพ้จมูกร่วมด้วย'),
            default               => new Finding('นานเกิน 10 วัน', Finding::YES, $since.' · '.$nose['evidence']),
        };

        $again = NoteReader::look($history, self::WORSE_AGAIN);
        $worse = new Finding('ดีขึ้นแล้วทรุด', $again['state'], $again['evidence']);

        $severe   = $this->severe($note, $length);
        $findings = [$long, $worse, $severe];

        [$result, $summary, $reason] = match (true) {
            $long->is(Finding::YES)     => [Assessment::MEETS, 'นานเกิน 10 วัน', 'อาการทางจมูกนานเกิน 10 วัน'],
            $worse->is(Finding::YES)    => [Assessment::MEETS, 'ดีขึ้นแล้วทรุด', 'อาการดีขึ้นแล้วกลับทรุดลง'],
            $severe->is(Finding::YES)   => [Assessment::MEETS, 'รุนแรงตั้งแต่ต้น', 'ไข้สูงร่วมกับน้ำมูกเป็นหนองหรือปวดใบหน้าอย่างน้อย 3 วัน'],
            $long->is(Finding::MISSING) => [Assessment::INSUFFICIENT, 'ไม่ได้บันทึกระยะเวลา', 'ไม่ได้บันทึกว่าเป็นมานานเท่าไร จึงยังสรุปไม่ได้'],
            $long->is(Finding::UNCLEAR) => [Assessment::BORDERLINE, 'นานเกิน 10 วัน แต่ไม่ชัด', $long->evidence],
            default                     => [Assessment::NOT_MET, 'ไม่เกิน 10 วัน', 'อาการไม่เกิน 10 วัน และไม่พบข้ออื่นที่เข้าเกณฑ์'],
        };

        return new Assessment($result, $summary, $reason, rule: self::RULE, findings: $findings);
    }

    /** @param  ?array{days: float, text: string}  $length */
    private function severe(VisitNote $note, ?array $length): Finding
    {
        $label = 'รุนแรงตั้งแต่ต้น (ไข้ 39°C ขึ้นไป)';
        if ($note->temperature === null) {
            return new Finding($label, Finding::MISSING);
        }
        $measured = 'วัดได้ '.$note->temperature.'°C';
        if ($note->temperature < 39.0) {
            return new Finding($label, Finding::NO, $measured);
        }
        $sign = NoteReader::look($note->everything(), self::PUS);
        if ($sign['state'] !== Finding::YES) {
            $sign = NoteReader::look($note->everything(), self::PAIN);
        }

        return match (true) {
            $sign['state'] !== Finding::YES => new Finding($label, Finding::UNCLEAR, $measured.' แต่ไม่พบน้ำมูกเป็นหนองหรือปวดใบหน้า'),
            $length === null                => new Finding($label, Finding::UNCLEAR, $measured.' · '.$sign['evidence'].' · ไม่ได้บันทึกระยะเวลา'),
            $length['days'] < 3             => new Finding($label, Finding::NO, $measured.' แต่เป็นมา '.$length['text']),
            default                         => new Finding($label, Finding::YES, $measured.' · '.$sign['evidence']),
        };
    }
}
