<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The hero at the top of every KPI page (docs/mockups/kpi-hero.html). */
class KpiHeroTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    private function page(string $code, array $query = []): string
    {
        return $this->actingAs(User::factory()->create())
            ->get(route('dashboard.kpi', ['code' => $code] + $query))->assertOk()->getContent();
    }

    private function hero(string $html): string
    {
        $this->assertSame(1, preg_match('#<section class="ov-hero kpi-hero.*?</section>#s', $html, $m), 'no hero');

        return $m[0];
    }

    public function test_the_hero_holds_the_result_the_filters_and_both_buttons(): void
    {
        $hero = $this->hero($this->page('KPI01', ['year' => 2569, 'quarter' => 2]));

        foreach (['id="countingMethodBtn"', 'id="hdcCompareBtn"', 'เทียบ HDC', 'name="year"', 'name="quarter"', 'name="month"',
            'ปีงบ 2569', 'ไตรมาส 2', 'data-kpi-result'] as $part) {
            $this->assertStringContainsString($part, $hero);
        }
        $this->assertMatchesRegularExpression('#<option value="2"\s+selected#', $hero);
    }

    public function test_kpi01_has_its_picture_and_a_kpi_without_one_has_none(): void
    {
        $this->assertStringContainsString('images/kpi/KPI01.png', $this->hero($this->page('KPI01')));
        $this->assertStringNotContainsString('images/kpi/', $this->hero($this->page('KPI02')));
    }
}
