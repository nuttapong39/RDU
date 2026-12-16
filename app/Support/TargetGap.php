<?php

namespace App\Support;

use App\Services\RduCalculationService;

/**
 * The numerator a KPI needs to pass with the same number of cases, and how far the current one is from it
 * (CONTEXT.md: จำนวนที่ต้องเปลี่ยนจึงจะผ่าน).
 */
class TargetGap
{
    /**
     * `limit` is the most cases allowed ('lower') or the fewest needed ('higher'); `change` is the distance
     * from the current numerator to it. Null when there are no cases to judge.
     *
     * @return array{limit: int, change: int, passes: bool}|null
     */
    public static function of(int $numerator, int $denominator, float $target, string $direction): ?array
    {
        if ($denominator <= 0) {
            return null;
        }

        $lower  = $direction === 'lower';
        // Judged on the rounded percentage, as RduCalculationService::getStatus() does.
        $passes = function (int $n) use ($denominator, $target, $lower): bool {
            $pct = RduCalculationService::percentage($n, $denominator);

            return $lower ? $pct <= $target : $pct >= $target;
        };

        // Start at the exact share, then take in what rounding lets through.
        $exact = $target * $denominator / 100;
        $limit = (int) ($lower ? floor($exact) : ceil($exact));
        $step  = $lower ? 1 : -1;
        while ($limit + $step >= 0 && $limit + $step <= $denominator && $passes($limit + $step)) {
            $limit += $step;
        }

        return ['limit' => $limit, 'change' => abs($numerator - $limit), 'passes' => $passes($numerator)];
    }
}
