<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** Group 6: acute bronchitis. No antibiotic by default, however long or yellow the cough; four exceptions. */
final class BronchitisCriteria implements DiseaseCriteria
{
    public const RULE = 'ตั้งต้นว่าไม่เข้าเกณฑ์ แม้เสมหะเปลี่ยนสีหรือไอนาน ยกเว้นพบข้อใดข้อหนึ่ง';

    public const PERTUSSIS = '/(?<!วัคซีน)(?<!วัคซีน )ไอกรน|\bpertus\w*|\bwhoop\w*/iu';

    /** Serious illness of the heart, lungs, kidneys, liver, nerves and muscles, or a weakened immune system. */
    private const CHRONIC_DX = ['I05', 'I06', 'I07', 'I08', 'I09', 'I34', 'I35', 'I36', 'I37', 'Z952', 'Z953', 'Z954', 'I20', 'I21', 'I22', 'I23', 'I24', 'I25', 'I42', 'I50', 'J41', 'J42', 'J43', 'J44', 'J45', 'J46', 'J47',
        'N183', 'N184', 'N185', 'N19', 'K703', 'K74', 'G12', 'G70', 'G71', 'B20', 'B21', 'B22', 'B23', 'B24', 'D8'];
    private const CHRONIC_WORDS = '/\bCOPD\b|\basthma\b|หอบหืด|\bCKD\b|\bCHF\b|\bIHD\b|\bCAD\b|\bheart\s+failure|โรคหัวใจ|ลิ้นหัวใจ|\bRHD\b|\b[MAT]VR\b|\bvalve\b|\bsevere\s+[MAT][SR]\b|ไตวาย|ไตเรื้อรัง|\bcirrhosis\b|ตับแข็ง|\bHIV\b|\bchemo\w*|เคมีบำบัด|ยากดภูมิ/iu';

    public function assess(VisitNote $note): Assessment
    {
        $severe    = SevereIllness::finding($note);
        $chronic   = $this->chronic($note);
        $elderly   = $this->elderly($note);
        $pertussis = $this->pertussis($note);
        $findings  = [$severe, $chronic, $elderly, $pertussis];

        [$result, $summary, $reason] = match (true) {
            $severe->is(Finding::YES)       => [Assessment::MEETS, 'อาการหนักทั้งระบบ', 'มีอาการหนักทั้งระบบ ซึ่งเป็นข้อยกเว้นที่ให้ยาได้'],
            $pertussis->is(Finding::YES)    => [Assessment::MEETS, 'สงสัยไอกรน', 'สงสัยไอกรนและได้ macrolide ในช่วงเวลาที่กำหนด'],
            $chronic->is(Finding::YES)      => [Assessment::BORDERLINE, 'มีโรคร่วมที่สำคัญ', 'มีโรคร่วมที่พิจารณาให้ยาได้ ควรให้แพทย์ทบทวน'],
            $elderly->is(Finding::YES)      => [Assessment::BORDERLINE, 'ผู้สูงอายุที่มีปัจจัยเสี่ยง', 'เป็นผู้สูงอายุที่มีปัจจัยเสี่ยงครบ ควรให้แพทย์ทบทวน'],
            $pertussis->is(Finding::UNCLEAR) => [Assessment::BORDERLINE, 'สงสัยไอกรน', 'สงสัยไอกรน แต่ยาหรือระยะเวลาไม่ตรงกับเกณฑ์'],
            $severe->is(Finding::MISSING, Finding::UNCLEAR) => SevereIllness::cannotTell(),
            $chronic->is(Finding::MISSING), $elderly->is(Finding::MISSING) => [Assessment::INSUFFICIENT, 'ข้อมูลโรคร่วมไม่ครบ', 'ไม่มีข้อมูลโรคร่วม ประวัตินอนโรงพยาบาล หรืออายุ จึงบอกไม่ได้ว่าเข้าข้อยกเว้นหรือไม่'],
            default                         => [Assessment::NOT_MET, 'ไม่พบข้อยกเว้น', 'หลอดลมอักเสบโดยทั่วไปไม่ต้องให้ยาปฏิชีวนะ และไม่พบข้อยกเว้น'],
        };

        $flags = [];
        if ($severe->is(Finding::YES)) {
            $flags[] = ['kind' => 'warning', 'text' => 'ควรตรวจว่าเป็นปอดอักเสบหรือไม่'];
        }
        if ($note->dxLike('J200', 'J201', 'J202') !== []) {
            $flags[] = ['kind' => 'info', 'text' => 'รหัสระบุเชื้อแบคทีเรีย แต่ระบบไม่พบผลตรวจเชื้อที่รองรับ จึงใช้เกณฑ์เดียวกับ J20.9'];
        }

        return new Assessment($result, $summary, $reason, rule: self::RULE, findings: $findings, flags: $flags);
    }

    private function chronic(VisitNote $note): Finding
    {
        $codes = $note->pastDxLike(...self::CHRONIC_DX);
        $typed = NoteReader::look($note->underlying(), self::CHRONIC_WORDS);
        $label = 'โรคร่วมที่สำคัญ (หัวใจ ปอด ไต ตับ ภูมิคุ้มกัน)';

        return match (true) {
            $codes !== []                     => new Finding($label, Finding::YES, 'รหัสโรค '.implode(', ', array_slice($codes, 0, 4))),
            $typed['state'] === Finding::YES  => new Finding($label, Finding::YES, $typed['evidence']),
            $note->pastDx === null            => new Finding($label, Finding::MISSING),
            default                           => new Finding($label, Finding::NO, 'ไม่พบในรหัสโรค 12 เดือน · '.($note->pmh === null ? 'ไม่ได้บันทึกโรคประจำตัว' : 'ไม่พบในโรคประจำตัวที่บันทึก')),
        };
    }

    private function elderly(VisitNote $note): Finding
    {
        $label = 'ผู้สูงอายุที่มีปัจจัยเสี่ยง';
        $age   = $note->age();
        if ($age === null) {
            return new Finding($label, Finding::MISSING);
        }
        if ($age <= 65) {
            return new Finding($label, Finding::NO, 'อายุ '.$age.' ปี');
        }

        $steroid = array_filter($note->drugs ?? [], fn (array $d) => preg_match('/prednisolone|dexamethasone/i', $d['name']) === 1 && preg_match('/eye|ear|cream|oint|vial|amp|inj|ตา|หู|ฉีด/iu', $d['name'].' '.$d['units'].' '.($d['dosageform'] ?? '')) !== 1);
        $factors = array_filter([
            $note->admitted ? 'นอนโรงพยาบาลในปีที่ผ่านมา' : null,
            $note->pastDxLike('E10', 'E11', 'E12', 'E13', 'E14') !== [] ? 'เบาหวาน' : null,
            $note->pastDxLike('I50') !== [] ? 'หัวใจล้มเหลว' : null,
            $steroid !== [] ? 'ได้สเตียรอยด์' : null,
        ]);

        $enough = count($factors) >= ($age > 80 ? 1 : 2);
        if (! $enough && ($note->pastDx === null || $note->admitted === null || $note->drugs === null)) {
            return new Finding($label, Finding::MISSING);
        }

        return new Finding($label, $enough ? Finding::YES : Finding::NO, 'อายุ '.$age.' ปี · '.($factors === [] ? 'ไม่พบปัจจัยเสี่ยง' : implode(', ', $factors)));
    }

    private function pertussis(VisitNote $note): Finding
    {
        $said = NoteReader::look($note->everything(), self::PERTUSSIS);
        if ($said['state'] !== Finding::YES) {
            return new Finding('สงสัยไอกรน', $said['state'], $said['evidence']);
        }

        $days  = $note->duration('/ไอ|\bcough/iu')['days'] ?? null;
        $limit = $note->age() === 0 || $note->dxLike('Z33', 'Z34', 'Z35', 'O') !== [] ? 42 : 21;
        $fits  = $note->antibioticsLike(AntibioticChecks::MACROLIDE) !== [] && $days !== null && $days <= $limit;

        return new Finding('สงสัยไอกรน', $fits ? Finding::YES : Finding::UNCLEAR, $said['evidence']);
    }
}
