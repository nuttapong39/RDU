<?php

namespace Tests\Unit\Criteria;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use PHPUnit\Framework\Attributes\DataProvider;

/** Group 1, sore throat: the Centor score adjusted for age, as a range when something was not written down. */
class PharyngitisCriteriaTest extends RespiratoryCriteriaTestCase
{
    private const FULL = ['temperature' => 38.5, 'hpi' => 'มีไข้ เจ็บคอ ไม่ไอ', 'pe' => 'HEENT : seen exudative tonsillitis , ant lymphadenopathy'];

    public function test_all_four_signs_in_an_adult_meet_the_criteria(): void
    {
        $a = $this->assess(self::FULL);

        $this->assertSame(Assessment::MEETS, $a->result);
        $this->assertSame([4, 4], $a->score);
        $this->assertSame('Centor 4', $a->summary);
    }

    public function test_an_unrecorded_sign_makes_a_range_and_is_not_counted_as_absent(): void
    {
        // the worked example of the mockup: fever +1, exudate +1, cough 0, node not written -> 2 or 3
        $a = $this->assess(['temperature' => 38.4, 'hpi' => 'เจ็บคอ มีไข้ ไอมีเสมหะ 2 วัน', 'pe' => 'HEENT: seen exudative tonsillitis']);

        $this->assertSame(Assessment::INSUFFICIENT, $a->result);
        $this->assertSame([2, 3], $a->score);
        $this->assertSame('Centor 2–3', $a->summary);
        $this->assertSame(Finding::MISSING, $this->finding($a, 'ต่อมน้ำเหลือง')->state);
        $this->assertNull($this->finding($a, 'ต่อมน้ำเหลือง')->evidence);
        $this->assertStringContainsString('ต่อมน้ำเหลือง', $a->reason);
    }

    public function test_a_range_that_stays_on_one_side_is_still_a_conclusion(): void
    {
        // 50 years (-1), no fever, coughing, no exudate; the node could add 1 at most -> -1 to 0
        $a = $this->assess(['age_days' => 50 * 366, 'hpi' => 'ไม่มีไข้ ไอ เจ็บคอ', 'pe' => 'HEENT : no exudative tonsillitis']);

        $this->assertSame(Assessment::NOT_MET, $a->result);
        $this->assertSame([-1, 0], $a->score);
    }

    public function test_two_points_is_borderline(): void
    {
        $a = $this->assess(['temperature' => 38.5, 'hpi' => 'มีไข้ ไอ', 'pe' => 'tonsil: no exudate , anterior lymphadenopathy']);

        $this->assertSame([2, 2], $a->score);
        $this->assertSame(Assessment::BORDERLINE, $a->result);
    }

    #[DataProvider('ages')]
    public function test_the_age_moves_the_score(int $years, int $expected): void
    {
        $this->assertSame([$expected, $expected], $this->assess(['age_days' => (int) ceil($years * 365.25)] + self::FULL)->score);
    }

    public static function ages(): array
    {
        return [[3, 5], [14, 5], [15, 4], [44, 4], [45, 3]];
    }

    public function test_the_real_birthday_decides_the_age_not_the_number_of_days(): void
    {
        // the 15th birthday can fall on day 5,478, which divided by 365.25 is still 14
        $this->assertSame([4, 4], $this->assess(['age_days' => 5478, 'age_years' => 15] + self::FULL)->score);
        $this->assertNotNull($this->assess(['age_days' => 1095, 'age_years' => 3] + self::FULL)->score);
    }

    public function test_under_three_the_score_is_not_used(): void
    {
        $a = $this->assess(['age_days' => 2 * 365] + self::FULL);

        $this->assertSame(Assessment::BORDERLINE, $a->result);
        $this->assertNull($a->score);
        $this->assertStringContainsString('3 ปี', $a->reason);
    }

    #[DataProvider('fevers')]
    public function test_fever(?float $temperature, ?string $hpi, string $state): void
    {
        $this->assertSame($state, $this->finding($this->assess(['temperature' => $temperature, 'hpi' => $hpi]), 'ไข้')->state);
    }

    public static function fevers(): array
    {
        return [
            'measured above 38'            => [38.1, null, Finding::YES],
            'a reading is taken to one decimal' => [38.04, 'ไม่มีไข้', Finding::NO],
            'exactly 38 is not above'      => [38.0, 'ไม่มีไข้', Finding::NO],
            'normal now, fever by history' => [37.2, 'เมื่อวานมีไข้ วันนี้เจ็บคอและไอ', Finding::UNCLEAR],
            'a hot body is a fever by history' => [37.2, 'ตัวร้อน เจ็บคอ', Finding::UNCLEAR],
            'normal now, denied'           => [37.2, 'เจ็บคอ ไม่ไข้ ไม่ไอ', Finding::NO],
            'normal now, never mentioned'  => [37.2, 'เจ็บคอ', Finding::NO],
            'a fever medicine is no fever' => [37.2, 'เจ็บคอ กินยาลดไข้ตอนเที่ยง', Finding::NO],
            'not measured'                 => [null, 'เจ็บคอ', Finding::MISSING],
            'an impossible reading'        => [3.7, 'เจ็บคอ', Finding::MISSING],
        ];
    }

    #[DataProvider('throats')]
    public function test_tonsil(string $pe, string $state): void
    {
        $this->assertSame($state, $this->finding($this->assess(['pe' => $pe]), 'ทอนซิล')->state);
    }

    public static function throats(): array
    {
        return [
            ['HEENT : seen exudative tonsillitis', Finding::YES],
            ["PE\n#acute exudative tonsillitis", Finding::YES],
            ['HEENT : tonsil grade 2 with a little exudate', Finding::YES],
            ['HEENT : red enlarge tonsill both sides', Finding::YES],
            ['throat : enlarge tonsil but no pus seen', Finding::YES],
            ['ทอนซิลโต แดง', Finding::YES],
            ['HEENT : no exudative tonsillitis', Finding::NO],
            ['throat : no seen exudative tonsils', Finding::NO],
            ['throat a little red, No exudative tonsil', Finding::NO],
            ['no exudates, tonsilar size normal', Finding::NO],
            ['ไม่มีหนองที่ทอนซิล', Finding::NO],
            ['ทอนซิลไม่โต', Finding::NO],
            ['tonsil not enlarged', Finding::NO],
            ['leg wound with pus', Finding::MISSING],
            ['Nose: pus both', Finding::MISSING],
            ['throat : enlarge + red tonsill', Finding::YES],
            ['one tonsil red c exadate', Finding::YES],
            ['throat: +- exudative tonsils', Finding::UNCLEAR],      // the doctor was not sure either
            ['throat: +- pus on one tonsill', Finding::UNCLEAR],
            ['#acute tonsillitis', Finding::UNCLEAR],
            ['# mild Tonsiltis', Finding::UNCLEAR],
            ['throat : red pharynx only', Finding::MISSING],
            ['otoscope : pus in the ear canal', Finding::MISSING],
            ['Lung : clear', Finding::MISSING],
        ];
    }

    #[DataProvider('nodes')]
    public function test_neck_node(string $pe, string $state): void
    {
        $this->assertSame($state, $this->finding($this->assess(['pe' => $pe]), 'ต่อมน้ำเหลือง')->state);
    }

    public static function nodes(): array
    {
        return [
            ['ant lymphadenopathy', Finding::YES],
            ['neck: lymphadenopathy , cough absent', Finding::YES],
            ['cough absent , neck lymphadenopath , tonsil with exudate', Finding::YES],
            ['ant lymphasdfenopathy', Finding::YES],
            ['cervical LN tender on both sides', Finding::YES],
            ['submandibular LN palpable, a little tender', Finding::YES],
            ['ต่อมน้ำเหลืองที่คอโต', Finding::YES],
            ['neck lymphadenopathy no sign of shock', Finding::YES],   // the denial belongs to what follows it
            ['lymphadenopathy : no', Finding::NO],
            ['no lymphadenopathy', Finding::NO],
            ['LN not palpable', Finding::NO],
            ['LN non-palpable', Finding::NO],
            ['cervical LN impalpable', Finding::NO],
            ['ต่อมน้ำเหลืองไม่โต', Finding::NO],
            ['lymphedema of the arm', Finding::MISSING],
            ['preauricular LN is tender', Finding::MISSING],
        ];
    }

    #[DataProvider('coughs')]
    public function test_absence_of_cough(?string $hpi, string $state): void
    {
        $this->assertSame($state, $this->finding($this->assess(['hpi' => $hpi]), 'ไม่ไอ')->state);
    }

    public static function coughs(): array
    {
        return [
            ['ไข้ ไม่ไอ เจ็บคอ', Finding::YES],
            ['ไม่ไข้ ไม่มีไอเสมหะ', Finding::YES],
            ['ไม่มีอาการไอ', Finding::YES],
            ['ปฏิเสธไข้ ไอ น้ำมูก', Finding::YES],
            ['ไข้ 2 วัน, ไอ -', Finding::YES],
            ['เจ็บคอ ไอ (-)', Finding::YES],
            ['ปฏิเสธแพ้ยา ไอ 2 วัน', Finding::NO],
            ['ไข้ ไอ 2 วัน', Finding::NO],
            ['ไม่ไข้ ไอ เจ็บคอ', Finding::NO],
            ['ไอ ไม่มีไข้', Finding::NO],
            ['เจ็บคอ', Finding::MISSING],
            ['ไม่มีไอเกิน 2 สัปดาห์', Finding::MISSING],     // the tuberculosis question, not this illness
            ['ไม่มีอาการไอเป็นเลือด', Finding::MISSING],
            ['เมื่อวานไอ วันนี้ไม่ไอ', Finding::UNCLEAR],
            [null, Finding::MISSING],
        ];
    }

    public function test_the_words_used_are_shown(): void
    {
        $a = $this->assess(self::FULL);

        $this->assertStringContainsString('38.5', $this->finding($a, 'ไข้')->evidence);
        $this->assertStringContainsString('seen exudative tonsillitis', $this->finding($a, 'ทอนซิล')->evidence);
        $this->assertStringContainsString('ant lymphadenopathy', $this->finding($a, 'ต่อมน้ำเหลือง')->evidence);
        $this->assertStringContainsString('ไม่ไอ', $this->finding($a, 'ไม่ไอ')->evidence);
        foreach ($a->findings as $f) {
            $this->assertLessThanOrEqual(90, mb_strlen((string) $f->evidence), 'a short passage, never the whole note');
        }
    }
}
