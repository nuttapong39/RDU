<?php

namespace Tests\Unit\Criteria;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use PHPUnit\Framework\Attributes\DataProvider;

/** Groups 2 to 10 of the criteria: sinus, ear, bronchitis, colds, influenza, bronchiolitis, epiglottitis. */
class OtherRespiratoryGroupsTest extends RespiratoryCriteriaTestCase
{
    // ---- 2 acute sinusitis ----

    #[DataProvider('sinuses')]
    public function test_acute_sinusitis(array $visit, string $result): void
    {
        $this->assertSame($result, $this->assess($visit + ['dx' => ['J019']])->result);
    }

    public static function sinuses(): array
    {
        return [
            'over 10 days with a runny nose'  => [['cc' => 'น้ำมูกข้น ปวดโหนกแก้ม 12 วัน'], Assessment::MEETS],
            'two weeks'                       => [['cc' => 'คัดจมูกมาราว 2 สัปดาห์'], Assessment::MEETS],
            'exactly 10 days is not over 10'  => [['cc' => 'มีน้ำมูก 10 วัน'], Assessment::NOT_MET],
            '11 days'                         => [['cc' => 'มีน้ำมูก 11 วัน'], Assessment::MEETS],
            'a month of pain, no nose signs'  => [['cc' => 'ปวดโพรงจมูก 1 เดือน', 'hpi' => 'ไม่มีน้ำมูก ไม่มีไข้'], Assessment::BORDERLINE],   // the document's own example
            'short and mild'                  => [['cc' => 'มีน้ำมูก 3 วัน'], Assessment::NOT_MET],
            'the note gives the length'       => [['cc' => 'ปวดศีรษะ', 'hpi' => '2 wk pta น้ำมูกเขียว'], Assessment::MEETS],
            'written as over 10 days'         => [['cc' => 'น้ำมูกเขียวนานเกิน 10 วัน'], Assessment::MEETS],
            'the nose has its own length'     => [['cc' => 'ไข้ 1 วัน', 'hpi' => 'น้ำมูก คัดจมูก 14 วัน'], Assessment::MEETS],
            'both lengths in one clause'      => [['cc' => 'ไข้ 1 วัน น้ำมูก 14 วัน'], Assessment::MEETS],
            'an older nose before a new fever' => [['cc' => 'ไข้ 1 วันก่อนมา', 'hpi' => '3 เดือนก่อนมามีน้ำมูกเรื่อยๆ พ่นจมูกแล้วพอทุเลา 1 วันก่อนมามีไข้'], Assessment::MEETS],
            'a new nose after an older cough' => [['cc' => 'ไอ', 'hpi' => '1 เดือนก่อนมาไอแห้ง 4 วันก่อนมามีน้ำมูก'], Assessment::NOT_MET],
            'high fever, the nose is not purulent' => [['cc' => 'น้ำมูกไม่เขียว 4 วัน', 'temperature' => 39.2], Assessment::NOT_MET],
            'better and went home'            => [['cc' => 'มีน้ำมูก 6 วัน', 'hpi' => 'อาการดีขึ้นแล้วกลับบ้าน'], Assessment::NOT_MET],
            'better and the fever went'       => [['cc' => 'มีน้ำมูก 6 วัน', 'hpi' => 'อาการดีขึ้นแล้วไข้ลดลง'], Assessment::NOT_MET],
            'no length written'               => [['cc' => 'มีน้ำมูก คัดจมูก'], Assessment::INSUFFICIENT],
            'got better, then worse'          => [['cc' => 'มีน้ำมูก 6 วัน', 'hpi' => 'อาการดีขึ้นแล้วกลับมาเป็นใหม่'], Assessment::MEETS],
            'severe from the start'           => [['cc' => 'น้ำมูกเขียว 3 วัน', 'temperature' => 39.0], Assessment::MEETS],
            'high fever for only 2 days'      => [['cc' => 'น้ำมูกเขียว 2 วัน', 'temperature' => 39.5], Assessment::NOT_MET],
            'allergic nose for a month'       => [['cc' => 'มีน้ำมูกใส 1 เดือน', 'dx' => ['J019', 'J304']], Assessment::BORDERLINE],
        ];
    }

    // ---- 3 chronic sinusitis ----

    public function test_chronic_sinusitis_needs_a_flare_written_down(): void
    {
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['J329'], 'pe' => 'acute exacerbation of chronic sinusitis'])->result);
        $this->assertSame(Assessment::INSUFFICIENT, $this->assess(['dx' => ['J329']])->result);
        $this->assertSame(Assessment::INSUFFICIENT, $this->assess(['dx' => ['J329'], 'hpi' => 'หอบหืดกำเริบ'])->result);
    }

    // ---- 4 and 5 the middle ear ----

    #[DataProvider('ears')]
    public function test_middle_ear(string $dx, string $pe, ?string $hpi, string $result): void
    {
        $this->assertSame($result, $this->assess(['dx' => [$dx], 'pe' => $pe, 'hpi' => $hpi])->result);
    }

    public static function ears(): array
    {
        return [
            'bulging drum'                     => ['H669', 'Otoscope : bulging TM left', null, Assessment::MEETS],
            'pus seen'                         => ['H669', 'otoscope : pus in the ear canal', null, Assessment::MEETS],
            'discharge with a hole in the drum' => ['H660', 'otoscope: discharge from the ear, TM perforated', null, Assessment::MEETS],
            'the drum is intact, so it is the outer ear' => ['H669', 'Otoscopy: some discharge in the ear canal, hazy but intact TM', null, Assessment::INSUFFICIENT],
            'looked at, nothing'               => ['H669', 'Otoscopy; Intact TM , no bulging', 'ปวดหู ไม่มีน้ำหรือหนองไหล', Assessment::NOT_MET],
            'not bulging, in Thai'             => ['H669', 'แก้วหูไม่โป่ง ไม่มีหนอง', null, Assessment::NOT_MET],
            'bulging, in Thai'                 => ['H669', 'แก้วหูซ้ายโป่ง', null, Assessment::MEETS],
            'the drum hidden by wax'           => ['H669', 'TM not seen due to wax', null, Assessment::INSUFFICIENT],
            'the drum not clear, in Thai'      => ['H669', 'เห็นแก้วหูไม่ชัด', null, Assessment::INSUFFICIENT],
            'red drum only'                    => ['H669', 'otoscope: red TM both sides', null, Assessment::NOT_MET],
            'the drum could not be seen'       => ['H669', 'TM not seen clearly today', null, Assessment::INSUFFICIENT],
            'no ear examination'               => ['H669', 'Lung : clear', 'ปวดหูซ้าย', Assessment::INSUFFICIENT],
            'pus by history, ear not examined' => ['H669', 'Lung : clear', 'เมื่อคืนปวดหู แล้วมีหนองไหลจากหู', Assessment::INSUFFICIENT],
            'a story of pus typed in the examination' => ['H669', 'เมื่อคืนปวดหู แล้วมีหนองไหลจากหู ยังฟังรู้เรื่อง', null, Assessment::INSUFFICIENT],
            'discharge that is not called pus' => ['H669', 'hazy TM and some discharge', null, Assessment::INSUFFICIENT],
            'bloody discharge'                 => ['H669', 'Otoscope: bloody yellow discharge from the ear', null, Assessment::INSUFFICIENT],
            'yellow discharge'                 => ['H669', 'Otoscope: yellow discharge from the ear', null, Assessment::MEETS],
            'maybe bulging'                    => ['H669', 'Otoscope: TM +- bulging', null, Assessment::INSUFFICIENT],
            'only wax was seen'                => ['H669', 'Otoscope: +- cerumen both sides', null, Assessment::INSUFFICIENT],
            'the drum could not be identified' => ['H669', 'Otoscope: cannot identify the TM', null, Assessment::INSUFFICIENT],
            'the finding is on the next line'  => ['H669', "Otoscope\nred ear canal", null, Assessment::NOT_MET],
            'a diagnosis line is no examination' => ['H669', "Lung : clear\n# AOM c TM bulging", null, Assessment::INSUFFICIENT],
            'nor is a plan'                    => ['H669', "Lung : clear\nPlan otoscope next visit", null, Assessment::INSUFFICIENT],
            'fluid behind the drum'            => ['H650', 'effusion behind both TM', 'หูอื้อมาก แต่ไม่มีหนองไหล', Assessment::NOT_MET],
        ];
    }

    public function test_an_effusion_code_with_pus_meets_and_says_the_code_may_be_wrong(): void
    {
        $a = $this->assess(['dx' => ['H659'], 'pe' => 'otoscope : pus per ear , TM perforate']);

        $this->assertSame(Assessment::MEETS, $a->result);
        $this->assertFlag('H66', $a);
    }

    public function test_the_evidence_of_an_ear_examination_is_what_was_seen_not_the_name_of_the_tool(): void
    {
        $a = $this->assess(['dx' => ['H669'], 'pe' => "HEENT : ok\nOtoscope\nred ear canal"]);

        $this->assertStringContainsString('red ear canal', $this->finding($a, 'แก้วหูโป่ง')->evidence);
    }

    public function test_the_age_table_is_named(): void
    {
        $mild   = $this->assess(['dx' => ['H669'], 'age_days' => 4 * 366, 'pe' => 'bulging TM left', 'temperature' => 37.5]);
        $severe = $this->assess(['dx' => ['H669'], 'age_days' => 4 * 366, 'pe' => 'bulging TM left', 'temperature' => 39.1]);

        $this->assertStringContainsString('เฝ้าดู', $mild->reason);
        $this->assertStringNotContainsString('เฝ้าดู', $severe->reason);
    }

    // ---- 6 bronchitis ----

    #[DataProvider('bronchitis')]
    public function test_bronchitis(array $visit, string $result): void
    {
        $this->assertSame($result, $this->assess($visit + ['dx' => ['J209'], 'cc' => 'ไอมีเสมหะ 3 วัน'])->result);
    }

    public static function bronchitis(): array
    {
        $roxi = ['name' => 'ROXITHROMYCIN TAB', 'units' => 'เม็ด', 'qty' => 14, 'usage' => 'กินครั้งละ 1 เม็ด วันละ 2 ครั้ง', 'antibiotic' => true];

        return [
            'ordinary'                         => [[], Assessment::NOT_MET],
            'yellow phlegm changes nothing'    => [['hpi' => 'ไอเสมหะเหลืองเขียว'], Assessment::NOT_MET],
            'low oxygen'                       => [['spo2' => 93], Assessment::MEETS],
            'oxygen of exactly 95'             => [['spo2' => 95], Assessment::NOT_MET],
            'breathing fast'                   => [['rr' => 30], Assessment::MEETS],
            'fast for an adult, not a toddler' => [['rr' => 34, 'age_days' => 3 * 366], Assessment::NOT_MET],
            'low blood pressure'               => [['bps' => 88], Assessment::MEETS],
            'a small child has a lower one'    => [['bps' => 88, 'age_days' => 5 * 366], Assessment::NOT_MET],
            'drowsy'                           => [['hpi' => 'ซึมลง กินไม่ได้'], Assessment::MEETS],
            'not drowsy'                       => [['hpi' => 'เด็กไม่ซึม วิ่งเล่นปกติ'], Assessment::NOT_MET],
            'water seeping is not drowsy'      => [['hpi' => 'หูขวามีน้ำซึม'], Assessment::NOT_MET],
            'depression screening'             => [['pe' => 'คัดกรองซึมเศร้า'], Assessment::NOT_MET],
            'low oxygen typed in the note'     => [['spo2' => null, 'hpi' => 'ไอ เหนื่อย SpO2 91-93 % room air'], Assessment::MEETS],
            'good oxygen typed in the note'    => [['spo2' => null, 'pe' => 'o2 sat =  97   % room air'], Assessment::NOT_MET],
            'fell, then rose after treatment'  => [['spo2' => null, 'pe' => 'sat=  89 % , พ่นยาแล้ว O2sat=97%'], Assessment::MEETS],
            'oxygen alone was not recorded'    => [['spo2' => null], Assessment::NOT_MET],
            'only a temperature was taken'     => [['rr' => null, 'spo2' => null, 'bps' => null], Assessment::INSUFFICIENT],
            'a child without a blood pressure' => [['bps' => null, 'age_days' => 5 * 366], Assessment::NOT_MET],
            'past illness could not be read'   => [['past_dx' => null], Assessment::INSUFFICIENT],
            'a steroid by injection at 82'     => [['age_days' => 30000, 'drugs' => [self::AMOXICILLIN, ['name' => 'DEXAMETHASONE INJ', 'units' => 'amp', 'qty' => 1, 'usage' => null, 'antibiotic' => false]]], Assessment::NOT_MET],
            'a steroid by mouth at 82'         => [['age_days' => 30000, 'drugs' => [self::AMOXICILLIN, ['name' => 'PREDNISOLONE', 'units' => 'เม็ด', 'qty' => 10, 'usage' => null, 'antibiotic' => false]]], Assessment::BORDERLINE],
            'whooping cough, length unknown'   => [['cc' => 'ไอ', 'hpi' => 'สงสัยไอกรน', 'drugs' => [$roxi]], Assessment::BORDERLINE],
            'vaccinated against whooping cough' => [['hpi' => 'ได้วัคซีนไอกรนครบ'], Assessment::NOT_MET],
            'no vital signs at all'            => [['temperature' => null, 'rr' => null, 'spo2' => null, 'bps' => null], Assessment::INSUFFICIENT],
            'chronic lung disease by code'     => [['past_dx' => ['J449']], Assessment::BORDERLINE],
            'chronic lung disease as typed'    => [['pmh' => 'เป็น COPD รับยาประจำ'], Assessment::BORDERLINE],
            'a heart valve typed in the history' => [['pmh' => 'HT', 'hpi' => 'case HT, S/P valve replacement กินยาสม่ำเสมอ วันนี้ไอ'], Assessment::BORDERLINE],
            'chemotherapy typed in the examination' => [['pe' => 'U/D CA colon on chemotherapy , Lung clear'], Assessment::BORDERLINE],
            'a heart valve by code'            => [['past_dx' => ['Z952']], Assessment::BORDERLINE],
            'asthma only being ruled out'      => [['pe' => 'Lung clear , R/O asthma'], Assessment::NOT_MET],
            'an underlying illness denied'     => [['hpi' => 'case ไอ ปฏิเสธโรคหัวใจ'], Assessment::NOT_MET],
            'denied illness as typed'          => [['pmh' => 'ปฏิเสธโรคประจำตัว ปฏิเสธการผ่าตัด'], Assessment::NOT_MET],
            '66 with diabetes and admission'   => [['age_days' => 24200, 'past_dx' => ['E119'], 'admitted' => true], Assessment::BORDERLINE],
            '66 admitted once'                 => [['age_days' => 24200, 'admitted' => true], Assessment::NOT_MET],
            '81 admitted once'                 => [['age_days' => 29700, 'admitted' => true], Assessment::BORDERLINE],
            'whooping cough given a macrolide' => [['hpi' => 'สงสัยไอกรน', 'drugs' => [$roxi]], Assessment::MEETS],
            'whooping cough given amoxicillin' => [['hpi' => 'สงสัยไอกรน'], Assessment::BORDERLINE],
            'whooping cough after 4 weeks'     => [['cc' => 'ไอ 4 สัปดาห์', 'hpi' => 'สงสัยไอกรน', 'drugs' => [$roxi]], Assessment::BORDERLINE],
        ];
    }

    public function test_an_oxygen_level_that_was_not_recorded_is_said_beside_the_result(): void
    {
        $this->assertStringContainsString('ไม่ได้บันทึก SpO₂', $this->finding($this->assess(['dx' => ['J209'], 'spo2' => null]), 'อาการหนัก')->evidence);
    }

    public function test_severe_bronchitis_asks_for_pneumonia_to_be_ruled_out(): void
    {
        $this->assertFlag('ปอดอักเสบ', $this->assess(['dx' => ['J209'], 'spo2' => 92]));
    }

    public function test_a_bacterial_bronchitis_code_needs_a_result_behind_it(): void
    {
        $this->assertFlag('ไม่พบผลตรวจ', $this->assess(['dx' => ['J200']]));
        $this->assertNoFlag('ไม่พบผลตรวจ', $this->assess(['dx' => ['J209']]));
    }

    // ---- 7 colds, laryngitis, croup ----

    public function test_a_cold_does_not_meet_unless_another_group_is_met(): void
    {
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J00'], 'cc' => 'น้ำมูกใส 3 วัน'])->result);
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['J069'], 'cc' => 'น้ำมูกเขียว 14 วัน'])->result);
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['J069'], 'temperature' => 39.0, 'hpi' => 'มีไข้ ไม่ไอ', 'pe' => 'seen exudative tonsillitis , ant lymphadenopathy'])->result);
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['J00'], 'pe' => 'bulging TM left'])->result);
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J00'], 'pe' => 'Nose: yellow discharge'])->result, 'the nose is not the ear');
    }

    public function test_croup_with_a_high_fever_and_severe_illness_is_for_a_doctor(): void
    {
        $a = $this->assess(['dx' => ['J050'], 'age_days' => 3 * 366, 'temperature' => 39.5, 'spo2' => 92]);

        $this->assertSame(Assessment::BORDERLINE, $a->result);
        $this->assertFlag('หลอดลมคออักเสบจากแบคทีเรีย', $a);
    }

    // ---- 8, 9, 10 ----

    public function test_influenza(): void
    {
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J101']])->result);
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['J111'], 'spo2' => 90])->result);
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['J111'], 'hpi' => 'ไข้ดีขึ้นแล้วกลับมาเป็นใหม่'])->result);
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J111'], 'hpi' => 'อาการดีขึ้นแล้วกลับบ้าน'])->result);
    }

    public function test_bronchiolitis(): void
    {
        $this->assertSame(Assessment::NOT_MET, $this->assess(['dx' => ['J219'], 'age_days' => 900])->result);
        $this->assertSame(Assessment::MEETS, $this->assess(['dx' => ['J219'], 'age_days' => 900, 'pe' => 'suspected secondary bacterial infection'])->result);
    }

    public function test_epiglottitis_always_meets_and_an_oral_drug_alone_is_questioned(): void
    {
        $a = $this->assess(['dx' => ['J051']]);
        $this->assertSame(Assessment::MEETS, $a->result);
        $this->assertFlag('ลงรหัสผิด', $a);

        $injected = ['name' => 'CEFTRIAXONE(CEF-3)', 'units' => 'Vial', 'qty' => 2, 'usage' => null, 'antibiotic' => true];
        $this->assertNoFlag('ลงรหัสผิด', $this->assess(['dx' => ['J051'], 'drugs' => [$injected]]));
    }

    public function test_every_finding_carries_a_state_the_page_can_show(): void
    {
        foreach (['J019', 'J329', 'H669', 'H650', 'J209', 'J00', 'J101', 'J219', 'J051'] as $dx) {
            $a = $this->assess(['dx' => [$dx]]);
            $this->assertNotNull($a->group, $dx);
            $this->assertNotEmpty($a->rule, $dx);
            foreach ($a->findings as $f) {
                $this->assertContains($f->state, [Finding::YES, Finding::NO, Finding::UNCLEAR, Finding::MISSING, Finding::FACT]);
            }
        }
    }
}
