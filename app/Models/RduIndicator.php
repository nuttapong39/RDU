<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RduIndicator extends Model
{
    /** Category keys in the order the menus list them, with their Thai names. */
    public const CATEGORIES = [
        'Antibiotic'     => 'ยาปฏิชีวนะ',
        'DrugQuality'    => 'คุณภาพยา',
        'PatientSafety'  => 'ความปลอดภัย',
        'ChronicDisease' => 'โรคเรื้อรัง',
    ];

    protected $fillable = [
        'code', 'name', 'category', 'description',
        'numerator_desc', 'denominator_desc',
        'target_value', 'target_direction', 'unit',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'target_value' => 'float',
        'is_active'    => 'boolean',
    ];

    public function results(): HasMany
    {
        return $this->hasMany(RduIndicatorResult::class, 'indicator_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order');
    }

    public function scopeByCategory(Builder $query, string $category): Builder
    {
        return $query->where('category', $category);
    }

    /** Label for narrow spaces such as the sidebar (config rdu.kpi_short_names); the full name when none is set. */
    public function shortName(): string
    {
        return (string) config('rdu.kpi_short_names.'.$this->code, $this->name);
    }

    /** Whether this KPI's HOSxP query is implemented (config rdu.hosxp_kpis); the rest are still query stubs. */
    public function hasHosxpQuery(): bool
    {
        return in_array($this->code, config('rdu.hosxp_kpis', []), true);
    }

    /**
     * Wording for the drug this KPI judges (config rdu.drug_groups) — antibiotics unless the KPI is
     * mapped to another group in rdu.kpi_drug_group.
     *
     * @return array{name: string, short: string, received: string, not_received: string, cost: string, doctor_rate: string, usage: string}
     */
    public function drugGroup(): array
    {
        $group = config('rdu.kpi_drug_group.'.$this->code, 'antibiotic');

        return config('rdu.drug_groups.'.$group, config('rdu.drug_groups.antibiotic'));
    }

    /** Whether the numerator counts the cases that GOT this KPI's drug (false only for config rdu.numerator_without_drug). */
    public function numeratorIsDrugReceived(): bool
    {
        return ! in_array($this->code, config('rdu.numerator_without_drug', []), true);
    }

    /** Whether getting this KPI's drug is the good outcome — e.g. ICS for asthma (KPI08), not antibiotics. */
    public function receivingDrugIsGood(): bool
    {
        return $this->numeratorIsDrugReceived() === ($this->target_direction === 'higher');
    }

    /**
     * What one denominator case is (config rdu.count_units) — a visit unless mapped in rdu.kpi_count_unit.
     *
     * @return array{name: string, title: string, counter: string, additive: bool}
     */
    public function countUnit(): array
    {
        $unit = config('rdu.kpi_count_unit.'.$this->code, 'visit');

        return config('rdu.count_units.'.$unit, config('rdu.count_units.visit'));
    }

    public function targetLabel(): string
    {
        $op = $this->target_direction === 'higher' ? '≥' : '≤';
        return "{$op} {$this->target_value}%";
    }
}
