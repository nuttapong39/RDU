<?php

namespace App\Criteria\Respiratory;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\NoteReader;
use App\Criteria\VisitNote;

/** Group 1: sore throat and tonsillitis. The Centor score adjusted for age; what is not written makes it a range. */
final class PharyngitisCriteria implements DiseaseCriteria
{
    public const RULE = 'เข้าเกณฑ์เมื่อได้ 3 คะแนนขึ้นไป · 2 คะแนนเป็นก้ำกึ่ง';

    /** "tonsil" however it is typed: tonsill, tronsil, tosil, tonsiltis. */
    private const TONSIL = '(?:t[ro]{1,2}ns[il]+\w*|tosil\w*)';

    /** Another place the pus may be. */
    private const NOT_THROAT = '/\bears?\b|otosc|otorr|\bTM\b|\bnos[ae]|\beyes?\b|\bwound|\bskin\b|\blegs?\b|\babscess|หู|จมูก|แผล|ผิวหนัง|ฝี/iu';

    public function assess(VisitNote $note): Assessment
    {
        $findings = $this->findings($note);
        $age      = $note->age();

        if ($age !== null && $age < 3) {
            return new Assessment(Assessment::BORDERLINE, 'อายุต่ำกว่า 3 ปี', 'อายุต่ำกว่า 3 ปี ไม่ใช้คะแนน Centor ควรให้แพทย์ทบทวน', findings: $findings, rule: self::RULE);
        }

        [$lowest, $highest] = match (true) {
            $age === null => [-1, 1],
            $age < 15     => [1, 1],
            $age < 45     => [0, 0],
            default       => [-1, -1],
        };
        $open = $age === null ? ['อายุ'] : [];
        foreach ($findings as $finding) {
            if ($finding->is(Finding::FACT)) {
                continue;
            }
            [$min, $max] = $finding->range();
            $lowest += $min;
            $highest += $max;
            if ($min !== $max) {
                $open[] = $finding->label;
            }
        }

        $result = $this->result($lowest) === $this->result($highest) ? $this->result($lowest) : Assessment::INSUFFICIENT;
        $score  = 'Centor '.self::signed($lowest).($lowest === $highest ? '' : '–'.self::signed($highest));

        return new Assessment(
            $result,
            $score,
            $result === Assessment::INSUFFICIENT
                ? 'ยังสรุปไม่ได้ เพราะบันทึกไม่ชัดหรือไม่ได้บันทึก: '.implode(', ', $open).' คะแนนจึงเป็นได้ตั้งแต่ '.self::signed($lowest).' ถึง '.self::signed($highest)
                : 'ได้ '.mb_substr($score, 7).' คะแนนตาม Centor ปรับตามอายุ',
            findings: $findings,
            rule: self::RULE,
            score: [$lowest, $highest],
        );
    }

    private function result(int $score): string
    {
        return match (true) {
            $score >= 3  => Assessment::MEETS,
            $score === 2 => Assessment::BORDERLINE,
            default      => Assessment::NOT_MET,
        };
    }

    /** @return list<Finding> */
    private function findings(VisitNote $note): array
    {
        $point = fn (string $label, array $read) => new Finding($label, $read['state'], $read['evidence'], match ($read['state']) {
            Finding::YES => '+1', Finding::NO => '0', default => '0–1',
        });
        $age = $note->age();

        return [
            $point('ไข้เกิน 38°C', $this->fever($note)),
            $point('ทอนซิลบวมหรือมีหนอง', $this->tonsil($note)),
            $point('ต่อมน้ำเหลืองคอโตหรือกดเจ็บ', $this->node($note)),
            $point('ไม่ไอ', $this->noCough($note)),
            new Finding('อายุ', $age === null ? Finding::MISSING : Finding::FACT, $age === null ? null : $age.' ปี',
                match (true) { $age === null => '−1–1', $age < 3 => null, $age < 15 => '+1', $age < 45 => '0', default => '−1' }),
        ];
    }

    private function fever(VisitNote $note): array
    {
        if ($note->temperature === null) {
            return ['state' => Finding::MISSING, 'evidence' => null];
        }
        $measured = 'วัดได้ '.$note->temperature.'°C';
        if ($note->temperature > 38.0) {
            return ['state' => Finding::YES, 'evidence' => $measured];
        }

        // Normal now, but the patient says there was a fever: neither a point nor the lack of one (agreed 2026-12-25).
        $history = NoteReader::look($note->history(), '/(?<!ลด)(?<!แก้)ไข้(?!เลือดออก|หวัด)|ตัวร้อน|\bfever\b/iu');

        return $history['state'] === Finding::YES || $history['state'] === Finding::UNCLEAR
            ? ['state' => Finding::UNCLEAR, 'evidence' => $measured.' แต่ประวัติว่า “'.$history['evidence'].'”']
            : ['state' => Finding::NO, 'evidence' => $measured];
    }

    private function tonsil(VisitNote $note): array
    {
        $swollen = NoteReader::look([$note->pe], '/enlarg\w*[^,;.\n]{0,24}\s'.self::TONSIL.'|'.self::TONSIL.'\s*(?:is\s+|are\s+)?(?:not\s+)?(?:enlarg\w*|swell\w*|swollen|gr(?:ade)?\.?\s*(?:[2-4]|i{2,3}|iv))|ทอนซิล\s*(?:ไม่)?\s*(?:โต|บวม)/iu');
        $exudate = NoteReader::look([$note->pe], '/ex[asu]*d\w*|\bpus\b|หนอง/iu', self::NOT_THROAT);

        if ($swollen['state'] === Finding::YES) {
            return $swollen;
        }
        if ($exudate['state'] !== Finding::MISSING) {
            return $exudate;
        }

        if ($swollen['state'] !== Finding::MISSING) {
            return $swollen;
        }

        // "tonsillitis" alone names the illness; it does not say what was seen
        $named = NoteReader::look([$note->pe], '/'.self::TONSIL.'|ทอนซิล/iu');

        return ['state' => $named['state'] === Finding::MISSING ? Finding::MISSING : Finding::UNCLEAR, 'evidence' => $named['evidence']];
    }

    private function node(VisitNote $note): array
    {
        return NoteReader::look(
            [$note->pe],
            '/lymph\w*(?:den[oi]\w*|fenopath\w*)|(?<=tender|palpa|enlar)[^,;\n]{0,34}\bLNs?\b|\bLNs?\b(?=[^,;\n]{0,34}(?:tend|palp|enlarg|โต|กดเจ็บ))|ต่อมน้ำเหลือง[^\s,;]{0,12}\s?(?:โต|กดเจ็บ)/iu',
            '/auricular|inguinal|axilla|iliac/iu'
        );
    }

    private function noCough(VisitNote $note): array
    {
        // "no cough for over 2 weeks" and "no blood when coughing" answer other questions
        $cough = NoteReader::look($note->everything(), '/ไอ(?!กรน|ซียู|โอ|บู|น้ำ|ศ|เป็นเลือด|ปนเลือด|\s*เกิน)|\bcough\w*(?!\s*(?:>|more))/iu');

        return ['evidence' => $cough['evidence'], 'state' => match ($cough['state']) {
            Finding::YES => Finding::NO,
            Finding::NO  => Finding::YES,
            default      => $cough['state'],
        }];
    }

    private static function signed(int $n): string
    {
        return $n < 0 ? '−'.abs($n) : (string) $n;
    }
}
