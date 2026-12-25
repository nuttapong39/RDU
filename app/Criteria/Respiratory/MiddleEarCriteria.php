<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/**
 * Groups 4 and 5: acute otitis media, and an effusion that is not suppurative. Both turn on the same look at the eardrum;
 * an effusion code with pus or a bulging drum meets the criteria, and its code is questioned.
 */
final class MiddleEarCriteria implements DiseaseCriteria
{
    public const RULE = 'เข้าเกณฑ์เมื่อแก้วหูโป่งหรือมีหนองไหล (ที่ไม่ได้มาจากหูชั้นนอก) แล้วดูอายุและความรุนแรง';

    /** The eardrum, "TB" and "YM" as mistyped for TM included. */
    private const DRUM        = '/\b(?:TMs?|TB|YM)\b|\btympan\w*|แก้วหู/iu';
    private const DRUM_UNSEEN = '/\b(?:not|no|can\s?not|can\'t)\s?(?:seen?|clear\w*|iden\w*|visuali\w*)[^,;\n]{0,12}\b(?:TMs?|tympan\w*)\b[^,;\n]*|\b(?:TMs?|tympan\w*)\s+(?:is\s+)?(?:not|can\s?not|can\'t)\s+(?:be\s+)?(?:seen?|clear\w*|iden\w*|visuali\w*)[^,;\n]*|ไม่เห็นแก้วหู|แก้วหู[^\s,;]{0,8}ไม่(?:ชัด|เห็น)/iu';
    /** An otoscope, with what was seen through it (often on the next line). */
    private const OTOSCOPE    = '/\bot+o\w*scop\w*\s*[:;,]?\s*[^\n]{0,60}/iu';
    private const WAX         = '/\bcerumen\b|\bwax\b|ขี้หู/iu';
    private const PUS         = '/\bpus\b|หนอง|\bott?orr\w*|\bdis?charge\b/iu';
    private const PURULENT    = '/\bpus\b|หนอง|\byellow\w*|\bgreen\w*|\bpurulent\b|\bott?orr\w*/iu';
    private const PERFORATED  = '/\bper[a-z]*f[a-z]*t\w*|ทะลุ/iu';
    private const ELSEWHERE   = '/จมูก|\bnos[ae]|\bskin\b|\bwound|\beyes?\b(?!.*\bTM)|throat|tonsil|pharyn|ทอนซิล|เสมหะ|sputum|culture|แผล|vagin/iu';

    public function __construct(private readonly bool $effusion = false) {}

    /** A fever of 39 or more, or severe pain, moves an ear to "treat" at every age. */
    public static function severe(VisitNote $note): bool
    {
        return ($note->temperature ?? 0) >= 39.0
            || NoteReader::look($note->history(), '/ปวดหู[^\s,;]{0,8}(?:มาก|รุนแรง)|\bsevere\s+(?:ear\s+)?pain/iu')['state'] === Finding::YES;
    }

    public function assess(VisitNote $note): Assessment
    {
        $pe      = $this->examination($note->pe);
        $exam    = $this->examined($pe);
        $bulging = $this->bulging($pe, $exam);
        $pus     = $this->pus($note, $pe, $exam);
        $age     = $note->age();
        $findings = [$bulging, $pus,
            new Finding('อายุ', $age === null ? Finding::MISSING : Finding::FACT, $age === null ? null : ($note->ageDays !== null && $age < 2 ? intdiv($note->ageDays, 30).' เดือน' : $age.' ปี'))];

        if ($bulging->is(Finding::YES) || $pus->is(Finding::YES)) {
            return new Assessment(
                Assessment::MEETS,
                $bulging->is(Finding::YES) ? 'แก้วหูโป่ง' : 'มีหนองไหลจากหู',
                ($bulging->is(Finding::YES) ? 'แก้วหูโป่ง ' : 'มีหนองไหลจากหู ').$this->advice($note, $pus->is(Finding::YES)),
                rule: self::RULE,
                findings: $findings,
                flags: $this->effusion ? [['kind' => 'warning', 'text' => 'รหัสอาจไม่ตรง: พบหนองหรือแก้วหูโป่ง ควรเป็น H66.x']] : [],
            );
        }

        if ($bulging->is(Finding::MISSING, Finding::UNCLEAR) || $pus->is(Finding::MISSING, Finding::UNCLEAR)) {
            return new Assessment(
                Assessment::INSUFFICIENT,
                $exam === null ? 'ไม่ได้บันทึกผลตรวจแก้วหู' : 'ผลตรวจหูไม่ชัด',
                $exam === null ? 'ไม่พบบันทึกผลตรวจแก้วหู จึงยังสรุปไม่ได้' : 'บันทึกเรื่องแก้วหูหรือหนองไม่ชัด จึงยังสรุปไม่ได้',
                rule: self::RULE,
                findings: $findings,
            );
        }

        return new Assessment(
            Assessment::NOT_MET,
            'แก้วหูไม่โป่ง ไม่มีหนอง',
            $this->effusion ? 'หูชั้นกลางมีน้ำขังโดยไม่มีหนองหรือแก้วหูโป่ง โดยทั่วไปไม่ต้องให้ยาปฏิชีวนะ' : 'ตรวจแก้วหูแล้วไม่พบว่าโป่งหรือมีหนองไหล',
            rule: self::RULE,
            findings: $findings,
        );
    }

    /** The examination without the lines that hold a diagnosis or a plan: they are not what was seen. */
    private function examination(?string $pe): string
    {
        return (string) preg_replace('/^\s*(?:#|imp\b|impression\b|plan\b|dx\b)[^\n]*/imu', '', (string) $pe);
    }

    /** The words that show the drum was looked at, or null. "Not seen TM" is not an examination. */
    private function examined(string $pe): ?string
    {
        $seen = (string) preg_replace(self::DRUM_UNSEEN, '', $pe);
        $drum = NoteReader::mention([$seen], self::DRUM);

        // an otoscope that met only wax, or a drum that could not be made out, says nothing about the drum
        return $drum ?? ($seen !== $pe || preg_match(self::WAX, $seen) === 1 ? null : NoteReader::mention([$seen], self::OTOSCOPE));
    }

    private function bulging(string $pe, ?string $exam): Finding
    {
        $seen = NoteReader::look([$pe], '/\bbulg\w*|แก้วหู[^\s,;]{0,6}โป่ง/iu');
        if ($seen['state'] === Finding::MISSING && $exam !== null) {
            return new Finding('แก้วหูโป่ง', Finding::NO, $exam);
        }

        return new Finding('แก้วหูโป่ง', $seen['state'], $seen['evidence']);
    }

    private function pus(VisitNote $note, string $pe, ?string $exam): Finding
    {
        $label = 'มีหนองไหลจากหู';
        $seen  = NoteReader::look([$pe], self::PUS, self::ELSEWHERE);
        $told  = NoteReader::look($note->history(), '/หนอง|\bott?orr\w*/iu', self::ELSEWHERE);

        if ($seen['state'] === Finding::YES) {
            $perforated = preg_match(self::PERFORATED, $pe) === 1;
            if ($exam === null && preg_match('/หนอง|ไหลออก/u', (string) $seen['evidence']) === 1) {
                return new Finding($label, Finding::UNCLEAR, $seen['evidence'].' (ไม่พบผลตรวจแก้วหู)');
            }
            if (! $perforated && (preg_match(self::PURULENT, (string) $seen['evidence']) !== 1 || preg_match('/\bblood/iu', (string) $seen['evidence']) === 1)) {
                return new Finding($label, Finding::UNCLEAR, $seen['evidence'].' (ไม่ได้ระบุว่าเป็นหนอง)');
            }

            // discharge outside a drum that is whole comes from the ear canal (otitis externa)
            $outer = preg_match('/\bexternal\b|หูชั้นนอก/iu', (string) $seen['evidence']) === 1
                || (preg_match('/\bintact\s+TM\b|\bTM\s+intact\b/iu', $pe) === 1 && ! $perforated);

            return $outer
                ? new Finding($label, Finding::UNCLEAR, $seen['evidence'].' (อาจมาจากหูชั้นนอก)')
                : new Finding($label, Finding::YES, $seen['evidence']);
        }
        if ($seen['state'] !== Finding::MISSING) {
            return new Finding($label, $seen['state'], $seen['evidence']);
        }
        if ($told['state'] === Finding::YES || $told['state'] === Finding::UNCLEAR) {
            return new Finding($label, Finding::UNCLEAR, 'ประวัติว่า “'.$told['evidence'].'” แต่ไม่ได้บันทึกว่าตรวจพบ');
        }

        return $exam !== null
            ? new Finding($label, Finding::NO, $told['evidence'] ?? $exam)
            : new Finding($label, Finding::MISSING, $told['evidence']);
    }

    /** The cell of the age table this patient falls in. */
    private function advice(VisitNote $note, bool $pus): string
    {
        $days  = $note->ageDays;
        $both  = preg_match('/\b(?:both|bilat\w*)\s+(?:TMs?|ears?)\b|\b(?:TMs?|ears?)\s+(?:both|bilat\w*)|หู[^\s,;]{0,10}(?:สองข้าง|ทั้ง\s?2\s?ข้าง|2\s?ข้าง)/iu', (string) $note->pe) === 1;
        $adult = $days === null || $days >= 15 * 365.25;

        return match (true) {
            $pus || self::severe($note)              => 'และเข้าเกณฑ์ให้ยาตามตารางอายุ',
            $adult || $days < 183                    => 'ช่วงอายุนี้ควรให้ยา',
            $note->age() < 2 && $both                   => 'เป็นสองข้างในเด็กต่ำกว่า 2 ปี ควรให้ยา',
            default                                  => 'อาการไม่รุนแรง ช่วงอายุนี้ให้ยาหรือเฝ้าดู 48–72 ชั่วโมงก็ได้',
        };
    }
}
