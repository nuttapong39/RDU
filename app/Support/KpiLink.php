<?php

namespace App\Support;

/**
 * The address of a KPI page that keeps the period the viewer is looking at. Every link to a KPI used to open
 * it on the default period, so choosing "ธันวาคม" on the overview and clicking a KPI showed the whole year.
 */
final class KpiLink
{
    /**
     * @param  array<string, mixed>|null  $query  the page's query string; null = the current request's
     */
    public static function to(string $code, ?array $query = null): string
    {
        return route('dashboard.kpi', ['code' => $code] + self::period($query ?? request()->query()));
    }

    /** The list of cases to review for a KPI, on the same period. */
    public static function cases(string $code, ?array $query = null): string
    {
        return route('cases.show', ['code' => $code] + self::period($query ?? request()->query()));
    }

    /**
     * Only the period parts of a query string, as whole numbers: year, then a quarter or a month (a quarter
     * excludes a month, and a month of 0 means the whole year, so neither is written). Anything else is dropped.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, int>
     */
    public static function period(array $query): array
    {
        $period = [];

        $year = self::whole($query['year'] ?? null);
        if ($year !== null) {
            $period['year'] = max(2560, min(2600, $year));
        }

        $quarter = self::whole($query['quarter'] ?? null);
        $month   = self::whole($query['month'] ?? null);
        if ($quarter !== null && $quarter >= 1 && $quarter <= 4) {
            $period['quarter'] = $quarter;
        } elseif ($month !== null && $month >= 1 && $month <= 12) {
            $period['month'] = $month;
        }

        return $period;
    }

    private static function whole(mixed $value): ?int
    {
        return is_scalar($value) && preg_match('/^\d{1,4}$/', (string) $value) === 1 ? (int) $value : null;
    }
}
