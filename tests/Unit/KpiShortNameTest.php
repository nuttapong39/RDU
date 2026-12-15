<?php

namespace Tests\Unit;

use App\Models\RduIndicator;
use Tests\TestCase;

/**
 * The sidebar cannot fit a full indicator name (50–115 characters), so each KPI has a short label
 * (config rdu.kpi_short_names) that wraps to at most two lines. No database is touched.
 */
class KpiShortNameTest extends TestCase
{
    protected bool $seedDrugCodeSets = false;

    /** About two lines of the sidebar's text column; longer labels get clipped by line-clamp-2 again. */
    private const MAX_LENGTH = 45;

    public function test_every_active_kpi_has_a_short_name_that_fits_the_sidebar(): void
    {
        $names = config('rdu.kpi_short_names');

        foreach (self::ACTIVE_KPI_CODES as $code) {
            $this->assertArrayHasKey($code, $names, "{$code} has no short name");
            $this->assertNotSame('', trim($names[$code]));
            $this->assertLessThanOrEqual(
                self::MAX_LENGTH,
                mb_strlen($names[$code]),
                "{$code} short name is too long for two sidebar lines: {$names[$code]}"
            );
        }
    }

    public function test_short_name_uses_the_configured_label(): void
    {
        $kpi = new RduIndicator(['code' => 'KPI10', 'name' => 'ร้อยละของผู้ป่วยเบาหวานที่ใช้ยา Metformin เป็นยาชนิดเดียว']);

        $this->assertSame(config('rdu.kpi_short_names.KPI10'), $kpi->shortName());
    }

    public function test_short_name_falls_back_to_the_full_name_when_none_is_configured(): void
    {
        $kpi = new RduIndicator(['code' => 'KPI99', 'name' => 'ตัวชี้วัดใหม่ที่ยังไม่มีชื่อย่อ']);

        $this->assertSame('ตัวชี้วัดใหม่ที่ยังไม่มีชื่อย่อ', $kpi->shortName());
    }
}
