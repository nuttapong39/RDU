<?php

namespace Tests\Unit\Criteria;

use App\Criteria\Assessment;
use App\Criteria\Finding;
use App\Criteria\Respiratory\RespiratoryCriteria;
use App\Criteria\VisitNote;
use PHPUnit\Framework\TestCase;

/**
 * docs/plans/kpi04-criteria-assessment.md: what the system proposes for one visit, given what was written in it.
 * The phrases are the short ones doctors really type (no visit, no patient); every expected result is worked out by
 * hand from the criteria document, not by the code.
 */
abstract class RespiratoryCriteriaTestCase extends TestCase
{
    protected const AMOXICILLIN = ['name' => 'AMOXICILLIN', 'units' => 'แค็บซูล', 'qty' => 30, 'usage' => 'รับประทาน ครั้งละ  1  เม็ด วันละ 3 ครั้ง หลังอาหาร', 'antibiotic' => true];

    /** An adult with nothing remarkable, given ten days of amoxicillin; a test states only what matters to it. */
    protected function assess(array $visit): Assessment
    {
        return (new RespiratoryCriteria)->assess(VisitNote::fromArray($visit + [
            'age_days' => 30 * 365, 'dx' => ['J029'], 'past_dx' => [], 'cc' => null, 'hpi' => null, 'pmh' => null, 'pe' => null,
            'temperature' => 37.0, 'rr' => 18, 'spo2' => 98, 'bps' => 120, 'admitted' => false, 'allergies' => [],
            'drugs' => [self::AMOXICILLIN],
        ]));
    }

    protected function finding(Assessment $a, string $label): Finding
    {
        foreach ($a->findings as $f) {
            if (str_contains($f->label, $label)) {
                return $f;
            }
        }
        $this->fail("no finding named {$label}");
    }

    protected function assertFlag(string $text, Assessment $a): void
    {
        $this->assertStringContainsString($text, implode("\n", array_column($a->flags, 'text')));
    }

    protected function assertNoFlag(string $text, Assessment $a): void
    {
        $this->assertStringNotContainsString($text, implode("\n", array_column($a->flags, 'text')));
    }
}
