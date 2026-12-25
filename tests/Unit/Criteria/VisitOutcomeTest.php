<?php

namespace Tests\Unit\Criteria;

use App\Criteria\Assessment;

/** The order the criteria are applied in, who is moved to borderline, and what is said about the drug. */
class VisitOutcomeTest extends RespiratoryCriteriaTestCase
{
    private const EAR_DROP = ['name' => '(หู) CHLORAMPHENICOL ear drop', 'units' => 'ขวด', 'qty' => 1, 'usage' => 'หยอดหู', 'antibiotic' => false];
    private const ROXI     = ['name' => 'ROXITHROMYCIN TAB', 'units' => 'เม็ด', 'qty' => 14, 'usage' => 'กินครั้งละ   1  เม็ด ก่อนอาหาร 30 นาที วันละ 2 ครั้ง', 'antibiotic' => true];

    // ---- before the criteria ----

    public function test_a_visit_with_only_an_ear_drop_is_not_assessed(): void
    {
        $a = $this->assess(['dx' => ['H669'], 'drugs' => [self::EAR_DROP]]);

        $this->assertSame(Assessment::NOT_ASSESSED, $a->result);
        $this->assertStringContainsString('ไม่ใช่ยาปฏิชีวนะชนิดกิน/ฉีด', $a->summary);
    }

    public function test_unreadable_drugs_do_not_make_it_a_visit_without_an_antibiotic(): void
    {
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J209'], 'drugs' => null])->result);
    }

    public function test_another_reason_for_an_antibiotic_wins(): void
    {
        $a = $this->assess(['dx' => ['J209', 'J18.9']]);

        $this->assertSame(Assessment::MEETS, $a->result);
        $this->assertSame('มีข้อบ่งใช้อื่น', $a->summary);
        $this->assertStringContainsString('J189', $a->reason);
    }

    public function test_with_another_reason_the_risk_is_still_shown_but_the_drug_is_not_judged(): void
    {
        // a quinolone may well be the right drug for the other illness
        $a = $this->assess(['dx' => ['J029', 'N390'], 'past_dx' => ['E119'], 'drugs' => [['name' => 'CIPROFLOXACIN', 'units' => 'เม็ด', 'qty' => 10, 'usage' => null, 'antibiotic' => true]]]);

        $this->assertFlag('เบาหวาน', $a);
        $this->assertNoFlag('CIPROFLOXACIN', $a);
    }

    public function test_a_code_the_criteria_leave_out_is_said_so(): void
    {
        $a = $this->assess(['dx' => ['H729']]);

        $this->assertSame(Assessment::NOT_ASSESSED, $a->result);
        $this->assertStringContainsString('ไม่มีเกณฑ์สำหรับรหัสนี้', $a->summary);
    }

    // ---- several groups at one visit ----

    public function test_one_group_that_meets_is_enough_and_the_other_is_kept(): void
    {
        $a = $this->assess(['dx' => ['J209', 'H669'], 'pe' => 'bulging TM left']);

        $this->assertSame(Assessment::MEETS, $a->result);
        $this->assertSame('ear', $a->group);
        $this->assertCount(1, $a->others);
        $this->assertSame('lung', $a->others[0]->group);
    }

    public function test_missing_information_outweighs_a_group_that_does_not_meet(): void
    {
        $this->assertSame(Assessment::INSUFFICIENT, $this->assess(['dx' => ['J209', 'H669'], 'pe' => 'Lung : clear'])->result);
    }

    // ---- risk and follow-up only soften "does not meet" ----

    public function test_a_patient_at_risk_is_borderline_not_a_failure(): void
    {
        $a = $this->assess(['dx' => ['J00'], 'past_dx' => ['N183']]);

        $this->assertSame(Assessment::BORDERLINE, $a->result);
        $this->assertStringContainsString('กลุ่มเสี่ยง', $a->summary);
        $this->assertFlag('N183', $a);
    }

    public function test_a_risk_typed_in_the_past_history_counts_and_a_denied_one_does_not(): void
    {
        $this->assertSame(Assessment::BORDERLINE, $this->assess(['dx' => ['J00'], 'pmh' => 'เป็น DM และ HT รับยาประจำ'])->result);
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J00'], 'pmh' => 'ปฏิเสธเบาหวาน'])->result);
        $this->assertSame(Assessment::BORDERLINE, $this->assess(['dx' => ['J00'], 'hpi' => 'case DM รับยาประจำ เป็นหวัด'])->result);
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J00'], 'hpi' => 'แม่เป็นเบาหวาน'])->result);
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J00'], 'pmh' => 'admit 2560'])->result);   // "DM" inside another word
    }

    public function test_a_risk_that_could_not_be_read_is_not_called_absent(): void
    {
        $a = $this->assess(['dx' => ['J00'], 'past_dx' => null]);

        $this->assertNoFlag('กลุ่มเสี่ยง: ไม่พบ', $a);
        $this->assertFlag('กลุ่มเสี่ยง: ตรวจไม่ครบ', $a);
    }

    public function test_a_child_under_two_is_at_risk(): void
    {
        $this->assertSame(Assessment::BORDERLINE, $this->assess(['dx' => ['J00'], 'age_days' => 700])->result);
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J00'], 'age_days' => 740])->result);
    }

    public function test_a_follow_up_visit_is_borderline(): void
    {
        $a = $this->assess(['dx' => ['J00'], 'hpi' => 'มาตามนัด อาการดีขึ้น']);

        $this->assertSame(Assessment::BORDERLINE, $a->result);
        $this->assertStringContainsString('มาตามนัด', $a->summary);
    }

    public function test_risk_does_not_change_the_other_results(): void
    {
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['H669'], 'pe' => 'bulging TM', 'past_dx' => ['E119']])->result);
        $this->assertSame(Assessment::INSUFFICIENT, $this->assess(['dx' => ['H669'], 'past_dx' => ['E119']])->result);
    }

    // ---- the drug: said beside the result, never changing it ----

    public function test_a_macrolide_without_a_penicillin_allergy_is_questioned(): void
    {
        $visit = ['dx' => ['J209'], 'drugs' => [self::ROXI]];

        $this->assertFlag('macrolide', $this->assess($visit));
        $this->assertNoFlag('macrolide', $this->assess($visit + ['allergies' => ['Amoxicillin']]));
        $this->assertNoFlag('macrolide', $this->assess($visit + ['allergies' => null]));   // not read: nothing can be said
        $this->assertNoFlag('macrolide', $this->assess($visit + ['hpi' => 'สงสัยไอกรน']));
        $this->assertSame($this->assess($visit)->result, $this->assess($visit + ['allergies' => ['Amoxicillin']])->result);
    }

    public function test_a_macrolide_is_questioned_even_beside_a_penicillin(): void
    {
        $this->assertFlag('macrolide', $this->assess(['dx' => ['J209'], 'drugs' => [self::ROXI, self::AMOXICILLIN]]));
    }

    public function test_each_drug_is_held_to_its_own_length(): void
    {
        $azithro = ['name' => 'AZITHROMYCIN', 'units' => 'เม็ด', 'qty' => 5, 'usage' => 'ครั้งละ 1 เม็ด วันละ 1 ครั้ง', 'antibiotic' => true];

        $this->assertFlag('เกณฑ์แนะนำ 5 วัน', $this->assess(['drugs' => [$azithro]]));
        $this->assertFlag('ได้ยา 10 วัน · เกณฑ์แนะนำ 10 วัน', $this->assess(['drugs' => [$azithro, self::AMOXICILLIN]]));
    }

    public function test_a_quinolone_or_third_generation_cephalosporin_is_questioned(): void
    {
        foreach (['OFLOXACIN', 'CEFTRIAXONE(CEF-3)', 'Cefixime'] as $name) {
            $this->assertFlag($name, $this->assess(['dx' => ['J00'], 'drugs' => [['name' => $name, 'units' => 'เม็ด', 'qty' => 10, 'usage' => null, 'antibiotic' => true]]]));
        }
        $this->assertNoFlag('Cephalexin', $this->assess(['dx' => ['J00'], 'drugs' => [['name' => 'Cephalexin', 'units' => 'เม็ด', 'qty' => 10, 'usage' => null, 'antibiotic' => true]]]));
    }

    public function test_the_days_of_treatment_are_worked_out_and_compared(): void
    {
        $amoxi = fn (float $qty, string $usage = 'ครั้งละ  1  เม็ด วันละ 3 ครั้ง') => ['drugs' => [['qty' => $qty, 'usage' => $usage] + self::AMOXICILLIN]];
        $kinds = fn (Assessment $a) => array_column(array_filter($a->flags, fn ($f) => str_contains($f['text'], 'วัน')), 'kind');

        $short = $this->assess($amoxi(20));
        $this->assertFlag('6.7 วัน', $short);
        $this->assertFlag('10 วัน', $short);
        $this->assertSame(['warning'], $kinds($short));
        $this->assertSame(['info'], $kinds($this->assess($amoxi(30))));
        $this->assertSame(['info'], $kinds($this->assess($amoxi(27))), 'one day either way is let pass');
        $this->assertSame(['warning'], $kinds($this->assess(['dx' => ['J019'], 'cc' => 'น้ำมูก 12 วัน'] + $amoxi(45))), 'the document\'s own example: 15 days');
        $this->assertSame(['info'], $kinds($this->assess(['dx' => ['J019'], 'cc' => 'น้ำมูก 12 วัน'] + $amoxi(42, 'ครั้งละ 2 เม็ด วันละ 3 เวลา'))));
        $this->assertSame([], array_filter($kinds($this->assess(['dx' => ['J209']] + $amoxi(6))), fn ($k) => $k === 'warning'), 'no length is set for bronchitis');
    }

    public function test_a_syrup_says_the_days_cannot_be_worked_out(): void
    {
        $syrup = ['name' => 'AMOXICILLIN SYR', 'units' => 'ขวด', 'qty' => 3, 'usage' => 'รับประทาน ครั้งละ 1 ช้อนชา วันละ 3 ครั้ง', 'antibiotic' => true];

        $this->assertFlag('คำนวณไม่ได้', $this->assess(['drugs' => [$syrup]]));
    }
}
