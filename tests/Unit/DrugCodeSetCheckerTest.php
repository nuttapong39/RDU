<?php

namespace Tests\Unit;

use App\Services\DrugCodeSetChecker;
use PHPUnit\Framework\TestCase;

/**
 * The checker on a real review of one hospital's antibiotic set (2026-12): it must raise what the pharmacist
 * review file raised — and nothing else, since a wrong warning wastes the pharmacist's time.
 */
class DrugCodeSetCheckerTest extends TestCase
{
    private const NOT_ANTIBIOTIC = ['1483852', '1483916', '1483867', '1000163', '1590006', '1483898', '1440208', '1510032', '1460177', '1483849',
        '1440403', '1460047', '1580013', '1600008', '1640030', '1000011', '1000202', '1460300', '1483815', '1460312', '1460110'];

    private const TOPICAL = ['1483788', '1520008', '1460106'];

    private const MISSING = ['1670021', '1670027', '1640002', '1680036'];

    private array $catalog;

    private array $setCodes;

    protected function setUp(): void
    {
        $fixture = require __DIR__.'/../Fixtures/antibiotic-catalog.php';
        $this->catalog  = array_merge($fixture['inSet'], $fixture['outside']);
        $this->setCodes = array_column($fixture['inSet'], 'icode');
    }

    /** @return array<string, list<string>> kind => codes */
    private function byKind(array $findings): array
    {
        $out = [];
        foreach ($findings as $f) {
            $out[$f['kind']][] = $f['code'];
        }

        return array_map(function (array $codes) { sort($codes); return $codes; }, $out);
    }

    private function sorted(array $codes): array
    {
        sort($codes);

        return $codes;
    }

    public function test_it_raises_exactly_what_the_pharmacist_review_raised(): void
    {
        $by = $this->byKind((new DrugCodeSetChecker())->findings('antibiotic', $this->catalog, $this->setCodes));

        $this->assertSame($this->sorted(self::NOT_ANTIBIOTIC), $by[DrugCodeSetChecker::NOT_ANTIBIOTIC] ?? []);
        $this->assertSame($this->sorted(self::TOPICAL), $by[DrugCodeSetChecker::TOPICAL] ?? []);
        $this->assertSame($this->sorted(self::MISSING), $by[DrugCodeSetChecker::MISSING] ?? []);
        $this->assertCount(3, $by);
    }

    public function test_a_drug_the_pharmacist_chose_to_keep_is_not_raised_again(): void
    {
        $findings = (new DrugCodeSetChecker())->findings('antibiotic', $this->catalog, $this->setCodes, ['1483852', '1670021']);
        $codes    = array_column($findings, 'code');

        $this->assertNotContains('1483852', $codes);
        $this->assertNotContains('1670021', $codes);
        $this->assertContains('1483916', $codes);
        $this->assertCount(count(self::NOT_ANTIBIOTIC) + count(self::TOPICAL) + count(self::MISSING) - 2, $findings);
    }

    public function test_a_drug_already_in_the_set_is_never_offered_to_add(): void
    {
        $withClindamycin = array_merge($this->setCodes, ['1670021']);
        $codes = array_column((new DrugCodeSetChecker())->findings('antibiotic', $this->catalog, $withClindamycin), 'code');

        $this->assertNotContains('1670021', $codes);
    }

    public function test_every_finding_says_what_the_drug_is_and_why(): void
    {
        foreach ((new DrugCodeSetChecker())->findings('antibiotic', $this->catalog, $this->setCodes) as $f) {
            $this->assertNotSame('', $f['name']);
            $this->assertNotSame('', $f['reason']);
        }
    }

    public function test_the_fresh_wound_set_is_checked_the_same_way_and_other_sets_are_not_checked(): void
    {
        $checker = new DrugCodeSetChecker();

        $this->assertNotSame([], $checker->findings('antibiotic_fresh_wound', $this->catalog, $this->setCodes));
        $this->assertSame([], $checker->findings('nsaid', $this->catalog, $this->setCodes));
        $this->assertTrue($checker->checks('antibiotic'));
        $this->assertFalse($checker->checks('ics'));
    }

    public function test_thai_names_that_merely_contain_ta_or_hu_are_not_taken_for_eye_or_ear_drugs(): void
    {
        $row = fn (string $icode, string $name, string $generic, string $category) => [
            'icode' => $icode, 'name' => $name, 'strength' => '', 'units' => '', 'dosageform' => 'INJECTIONS', 'generic_name' => $generic,
            'drugcategory' => $category, 'therapeuticgroup' => '', 'antibiotic' => false, 'active' => true,
        ];
        $catalog = [
            $row('1', 'เซฟตาซิดีม 1 g', 'CEFTAZIDIME', 'ANTIBIOTICS'),
            $row('2', 'Epoetin (กระตุ้นเม็ดเลือด)', 'ERYTHROPOIETIN', 'HEMATOPOIETIC'),
            $row('3', '(ตา) CHLORAMPHENICOL', 'CHLORAMPHENICOL', 'ANTIBIOTICS'),
            $row('4', 'หยอดหู OFLOXACIN', 'OFLOXACIN', 'ANTIBIOTICS'),
        ];
        $checker = new DrugCodeSetChecker();

        // A Thai-named ceftazidime outside the set is offered, and inside the set it is left alone.
        $this->assertSame(['1'], array_column($checker->findings('antibiotic', $catalog, []), 'code'));
        $inSet = $checker->findings('antibiotic', $catalog, ['1', '2', '3', '4']);
        $this->assertSame(['3' => DrugCodeSetChecker::TOPICAL, '4' => DrugCodeSetChecker::TOPICAL], array_column($inSet, 'kind', 'code'));
    }

    public function test_the_hosxp_antibiotic_flag_is_not_trusted(): void
    {
        // HOSxP flagged all 66 as antibiotics, including an antifungal and a steroid inhaler.
        $this->assertContains('1483852', array_column((new DrugCodeSetChecker())->findings('antibiotic', array_map(
            fn (array $d) => ['antibiotic' => true] + $d, $this->catalog
        ), $this->setCodes), 'code'));
    }

    // ---- an antibiotic that acts on the whole body (the KPI04 criteria assess nothing else) ----

    #[\PHPUnit\Framework\Attributes\DataProvider('systemic')]
    public function test_it_tells_an_oral_or_injected_antibiotic_from_the_rest_of_the_set(array $drug, bool $expected): void
    {
        $this->assertSame($expected, (new DrugCodeSetChecker)->isSystemicAntibiotic($drug));
    }

    public static function systemic(): array
    {
        return [
            'capsule'                => [['name' => 'AMOXICILLIN', 'dosageform' => 'CAPSULE'], true],
            'injection'              => [['name' => 'CEFTRIAXONE(CEF-3)', 'units' => 'Vial'], true],
            'ear drop'               => [['name' => '(หู) CHLORAMPHENICOL ear drop'], false],
            'eye ointment'           => [['name' => 'TETRACYCLINE', 'dosageform' => 'EYE OINTMENT'], false],
            'skin cream'             => [['name' => 'FUSIDIC ACID CREAM'], false],
            'antifungal'             => [['name' => 'KETOCONAZOLE', 'drugcategory' => 'antibiotic'], false],
            'steroid inhaler'        => [['name' => 'BUDESONIDE NASAL SPRAY'], false],
            'a name the rules do not know: the pharmacist put it in the set' => [['name' => 'IBIAMOX'], true],
        ];
    }
}
