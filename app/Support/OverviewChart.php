<?php

namespace App\Support;

/**
 * Geometry for the overview page's SVG charts. The page loads no chart library (an earlier overview chart
 * put lower- and higher-is-better KPIs on one axis and was removed), so the Blade view draws plain SVG from
 * the numbers computed here: a status donut, a per-KPI monthly trend and a sparkline.
 */
final class OverviewChart
{
    /**
     * Percentage points a result is on the wrong side of its target: positive = worse than the target
     * (above it for a lower-is-better KPI, below it for a higher-is-better one), negative = better.
     */
    public static function gap(float $pct, float $target, string $direction): float
    {
        $diff = $pct - $target;

        return $direction === 'higher' ? -$diff : $diff;
    }

    public static function gapText(?float $pct, float $target, string $direction): string
    {
        if ($pct === null) {
            return 'ยังไม่มีข้อมูลในช่วงนี้';
        }

        $gap = round(self::gap($pct, $target, $direction), 1);
        if ($gap == 0.0) {
            return 'พอดีเป้า';
        }

        $points = number_format(abs($gap), 1);
        if ($gap > 0) {
            return ($direction === 'higher' ? 'ต่ำกว่าเป้า ' : 'เกินเป้า ').$points.' จุด';
        }

        return 'ดีกว่าเป้า '.$points.' จุด';
    }

    /**
     * How the latest month with a result moved from the month with a result before it, in percentage points.
     * `good` follows the target's direction (down is good for a lower-is-better KPI). Null with fewer than two
     * months to compare, or for a KPI that has no monthly series.
     *
     * @param  list<array{label: string, pct: ?float}>|null  $series  one point per fiscal month, as getOverviewTrends() gives them
     * @return array{points: float, good: bool, label: string}|null
     */
    public static function monthChange(?array $series, string $direction): ?array
    {
        $counted = array_values(array_filter($series ?? [], fn (array $p) => $p['pct'] !== null));
        if (count($counted) < 2) {
            return null;
        }

        [$before, $latest] = array_slice($counted, -2);
        $diff = round($latest['pct'] - $before['pct'], 1);

        return [
            'points' => abs($diff),
            'good'   => $direction === 'higher' ? $diff >= 0 : $diff <= 0,
            'label'  => $latest['label'],
        ];
    }

    /**
     * Donut segments, in the order given, skipping statuses with no KPI.
     *
     * @param  array<string, int>  $counts  status => number of KPIs
     * @return list<array{key: string, value: int, share: float, circumference: float, length: float, offset: float}>
     */
    public static function donut(array $counts, float $radius): array
    {
        $total = array_sum($counts);
        if ($total <= 0) {
            return [];
        }

        $circumference = 2 * M_PI * $radius;
        $offset        = 0.0;
        $segments      = [];

        foreach ($counts as $key => $value) {
            if ($value <= 0) {
                continue;
            }
            $share      = $value / $total;
            $length     = $circumference * $share;
            $segments[] = [
                'key' => (string) $key, 'value' => (int) $value, 'share' => $share,
                'circumference' => $circumference, 'length' => $length, 'offset' => $offset,
            ];
            $offset += $length;
        }

        return $segments;
    }

    /**
     * Sparkline of the months that have a result, with the target as a reference line.
     *
     * @param  list<array{pct: ?float}>  $series  one point per fiscal month, in order
     * @return array{points: list<array{x: float, y: float, label: string}>, last: array{x: float, y: float, label: string}, targetY: float}|null
     */
    public static function sparkline(array $series, float $target, int $width = 110, int $height = 34): ?array
    {
        $count = count($series);
        $plot  = [];
        foreach ($series as $i => $point) {
            if (($point['pct'] ?? null) !== null) {
                $plot[] = [$i, (float) $point['pct'], (string) ($point['label'] ?? '')];
            }
        }
        if ($plot === []) {
            return null;
        }

        $pad  = 3.0;
        $max  = max($target * 1.3, max(array_column($plot, 1)), 5.0);
        $x    = fn (int $i): float => $count > 1 ? $pad + ($width - 2 * $pad) * $i / ($count - 1) : $width / 2;
        $y    = fn (float $v): float => $height - $pad - ($height - 2 * $pad) * $v / $max;
        $pts  = array_map(fn ($p) => ['x' => $x($p[0]), 'y' => $y($p[1]), 'label' => $p[2]], $plot);

        return ['points' => $pts, 'last' => $pts[array_key_last($pts)], 'targetY' => $y($target)];
    }

    /**
     * Monthly bars (result %), an optional year-to-date line and the target line of one KPI.
     *
     * @param  list<array{label: string, pct: ?float, num: int, den: int, cum_pct: ?float}>  $series  one point per fiscal month
     * @return array{
     *     width: int, height: int, max: float, targetY: float, left: float, right: float,
     *     grid: list<array{y: float, label: string}>,
     *     months: list<array{x: float, label: string, hasData: bool}>,
     *     bars: list<array{x: float, y: float, width: float, height: float, label: string, pct: float, num: int, den: int}>,
     *     line: list<array{x: float, y: float, label: string, pct: float}>|null
     * }
     */
    public static function trend(array $series, float $target, int $width = 640, int $height = 270): array
    {
        $padL = 36.0;
        $padR = 12.0;
        $padT = 14.0;
        $padB = 30.0;

        $values = [$target];
        foreach ($series as $p) {
            foreach (['pct', 'cum_pct'] as $k) {
                if (($p[$k] ?? null) !== null) {
                    $values[] = (float) $p[$k];
                }
            }
        }
        $max = max(10.0, ceil(max($values) * 1.18 / 10) * 10);

        $innerW   = $width - $padL - $padR;
        $innerH   = $height - $padT - $padB;
        $baseline = $padT + $innerH;
        $slot     = $series === [] ? $innerW : $innerW / count($series);
        $y        = fn (float $v): float => $baseline - ($v / $max) * $innerH;

        $grid = [];
        for ($i = 0; $i <= 4; $i++) {
            $v      = $max / 4 * $i;
            $grid[] = ['y' => $y($v), 'label' => (string) round($v)];
        }

        $months = $bars = $line = [];
        foreach ($series as $i => $p) {
            $cx      = $padL + $slot * $i + $slot / 2;
            $hasData = ($p['den'] ?? 0) > 0;
            $months[] = ['x' => $cx, 'label' => (string) $p['label'], 'hasData' => $hasData];

            if (($p['pct'] ?? null) !== null) {
                $h      = max(2.0, $baseline - $y((float) $p['pct']));
                $bars[] = [
                    'x' => $cx - $slot * 0.26, 'y' => $baseline - $h, 'width' => $slot * 0.52, 'height' => $h,
                    'label' => (string) $p['label'], 'pct' => (float) $p['pct'], 'num' => (int) $p['num'], 'den' => (int) $p['den'],
                ];
            }
            if ($hasData && ($p['cum_pct'] ?? null) !== null) {
                $line[] = ['x' => $cx, 'y' => $y((float) $p['cum_pct']), 'label' => (string) $p['label'], 'pct' => (float) $p['cum_pct']];
            }
        }

        return [
            'width' => $width, 'height' => $height, 'max' => $max, 'targetY' => $y($target),
            'left' => $padL, 'right' => $width - $padR,
            'grid' => $grid, 'months' => $months, 'bars' => $bars, 'line' => $line === [] ? null : $line,
        ];
    }
}
