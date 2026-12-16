<?php

namespace Tests\Unit;

use App\Support\TargetGap;
use Tests\TestCase;

/** How many cases separate a result from its target (CONTEXT.md: จำนวนที่ต้องเปลี่ยนจึงจะผ่าน). */
class TargetGapTest extends TestCase
{
    public function test_a_lower_target_says_the_most_cases_allowed_and_how_many_to_drop(): void
    {
        // 340/399 = 85.2%; 159/399 = 39.8% passes ≤ 40%, 160/399 = 40.1% does not.
        $this->assertSame(['limit' => 159, 'change' => 181, 'passes' => false], TargetGap::of(340, 399, 40, 'lower'));
    }

    public function test_a_higher_target_says_the_fewest_cases_needed_and_how_many_to_add(): void
    {
        $this->assertSame(['limit' => 160, 'change' => 40, 'passes' => false], TargetGap::of(120, 200, 80, 'higher'));
    }

    public function test_a_passing_result_says_how_far_it_is_from_the_limit(): void
    {
        $this->assertSame(['limit' => 160, 'change' => 22, 'passes' => true], TargetGap::of(182, 200, 80, 'higher'));
        $this->assertSame(['limit' => 80, 'change' => 30, 'passes' => true], TargetGap::of(50, 200, 40, 'lower'));
    }

    public function test_the_limit_follows_the_rounding_the_status_uses(): void
    {
        // 801/2000 = 40.05% rounds to 40.1% (fail); 800/2000 = 40% passes.
        $this->assertSame(800, TargetGap::of(900, 2000, 40, 'lower')['limit']);
    }

    public function test_a_zero_target_allows_no_case_at_all(): void
    {
        $this->assertSame(['limit' => 0, 'change' => 2, 'passes' => false], TargetGap::of(2, 800, 0, 'lower'));
    }

    public function test_no_cases_means_no_gap(): void
    {
        $this->assertNull(TargetGap::of(0, 0, 40, 'lower'));
    }
}
