<?php

namespace App\View;

use App\Models\RduIndicator;
use App\Services\HdcDataService;
use App\Services\StatusSnapshotService;

/**
 * The sidebar's KPI list for pages that do not calculate KPIs themselves (settings pages). Statuses come from the
 * last snapshot (CONTEXT.md: ภาพสถานะล่าสุด), so opening such a page never queries HOSxP.
 */
class SidebarKpiList
{
    public function __construct(private StatusSnapshotService $snapshot, private HdcDataService $hdc) {}

    /** @return array{kpiByCategory: \Illuminate\Support\Collection, categories: array<string, string>} */
    public function viewData(): array
    {
        $statuses = array_column($this->snapshot->latest()['kpis'], 'status', 'code');

        $items = RduIndicator::active()->ordered()->get()->map(fn (RduIndicator $indicator) => [
            'indicator' => $indicator,
            'status'    => $statuses[$indicator->code] ?? 'na',
            'source'    => ! $indicator->hasHosxpQuery() && $this->hdc->isLinked($indicator->code) ? 'hdc' : 'hosxp',
        ]);

        return [
            'kpiByCategory' => $items->groupBy(fn (array $item) => $item['indicator']->category),
            'categories'    => RduIndicator::CATEGORIES,
        ];
    }
}
