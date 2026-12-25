<?php

namespace App\Criteria;

/**
 * What one visit's record says, as the criteria read it. Held in memory while a page is made and never stored, cached or
 * logged (docs/adr/0009, 0010). A part HOSxP would not give up is null, which reads as "not written down".
 */
final readonly class VisitNote
{
    /** A length of time: over?, number, days | weeks | months. */
    private const LENGTH = '/(เกิน|มากกว่า|>)?\s*(\d+(?:\.\d+)?)\s*(?:(วัน|days?\b|d\b)|(สัปดาห์|อาทิตย์|wks?\b|weeks?\b)|(เดือน|mo\b|months?\b))/';

    /**
     * @param  list<string>  $dx  every diagnosis of the visit, without dots
     * @param  ?int  $ageYears  completed years at the visit
     * @param  ?list<string>  $pastDx  every diagnosis of the last 12 months, this visit included; null when they could not be read
     * @param  ?bool  $admitted  in the last 12 months; null when it could not be read
     * @param  ?list<string>  $allergies  drug names; null when they could not be read
     * @param  ?list<array{name: string, units: ?string, qty: ?float, usage: ?string, antibiotic: bool}>  $drugs  `antibiotic`: a KPI antibiotic that acts on the whole body; null when they could not be read
     */
    public function __construct(
        public ?int $ageDays,
        public ?int $ageYears,
        public array $dx,
        public ?array $pastDx,
        public ?string $cc,
        public ?string $hpi,
        public ?string $pmh,
        public ?string $pe,
        public ?float $temperature,
        public ?float $rr,
        public ?float $spo2,
        public ?float $bps,
        public ?bool $admitted,
        public ?array $allergies,
        public ?array $drugs,
    ) {}

    /** @param  array<string, mixed>  $v  a row of App\Queries\VisitNotesQuery */
    public static function fromArray(array $v): self
    {
        // a reading outside what a living body gives is a typing slip (3.7, 385), not a measurement
        $reading = fn (string $key, float $min, float $max): ?float => isset($v[$key]) && (float) $v[$key] >= $min && (float) $v[$key] <= $max ? round((float) $v[$key], 1) : null;
        $codes   = fn (string $key): array => array_values(array_unique(array_filter(array_map(fn ($c) => strtoupper(str_replace('.', '', trim((string) $c))), $v[$key] ?? []))));

        $days = isset($v['age_days']) && (int) $v['age_days'] >= 0 ? (int) $v['age_days'] : null;

        return new self(
            ageDays: $days, ageYears: $v['age_years'] ?? ($days === null ? null : (int) floor($days / 365.25)),
            dx: $codes('dx'), pastDx: isset($v['past_dx']) ? $codes('past_dx') : null,
            cc: $v['cc'] ?? null, hpi: $v['hpi'] ?? null, pmh: $v['pmh'] ?? null, pe: $v['pe'] ?? null,
            temperature: $reading('temperature', 30, 45), rr: $reading('rr', 5, 120), spo2: $reading('spo2', 40, 100) ?? self::typedSpo2([$v['cc'] ?? null, $v['hpi'] ?? null, $v['pe'] ?? null]), bps: $reading('bps', 40, 300),
            admitted: isset($v['admitted']) ? (bool) $v['admitted'] : null,
            allergies: $v['allergies'] ?? null,
            drugs: $v['drugs'] ?? null,
        );
    }

    /**
     * The oxygen level as typed in the notes ("O2sat=98%RA", "SpO2 91-93 %RA"): many hospitals leave HOSxP's own field empty.
     * The lowest one, since a later reading may be after treatment.
     *
     * @param  list<?string>  $texts
     */
    private static function typedSpo2(array $texts): ?float
    {
        preg_match_all('/(?:sp\s?o2|o2\s?sat|\bsat)\s*[=:]?\s*(\d{2,3})(?!\d)/iu', implode("\n", array_filter($texts)), $m);
        $levels = array_filter(array_map('floatval', $m[1] ?? []), fn (float $level) => $level >= 40 && $level <= 100);

        return $levels === [] ? null : min($levels);
    }

    /** Whole years, or null when the age is not known. */
    public function age(): ?int
    {
        return $this->ageYears;
    }

    /** @return list<string> the diagnoses that begin with one of these */
    public function dxLike(string ...$prefixes): array
    {
        return self::like($this->dx, $prefixes);
    }

    /** @return list<string> the diagnoses of the last 12 months that begin with one of these */
    public function pastDxLike(string ...$prefixes): array
    {
        return self::like(array_values(array_unique([...($this->pastDx ?? []), ...$this->dx])), $prefixes);
    }

    /** @return list<array{name: string, units: ?string, qty: ?float, usage: ?string, antibiotic: bool}> */
    public function antibiotics(): array
    {
        return array_values(array_filter($this->drugs ?? [], fn (array $d) => $d['antibiotic']));
    }

    /** What the patient told: chief complaint and present illness. @return list<?string> */
    public function history(): array
    {
        return [$this->cc, $this->hpi];
    }

    /**
     * The illnesses the patient lives with, as typed: the past history, and what follows "case", "U/D", "known" or
     * "โรคประจำตัว" in the other notes. The rest of those notes is left out: "R/O asthma" is not an asthma patient.
     *
     * @return list<?string>
     */
    public function underlying(): array
    {
        preg_match_all('/(?:\bcase\b|\bU\s?\/\s?D\b|\bunderlying\b|\bknown?\b|โรคประจำตัว)[^\n]{0,160}/iu', implode("\n", array_filter([$this->hpi, $this->pe])), $m);

        return [$this->pmh, ...($m[0] ?? [])];
    }

    /** The history and the examination. @return list<?string> */
    public function everything(): array
    {
        return [$this->cc, $this->hpi, $this->pe];
    }

    /**
     * How long the patient has been ill, as written: the length given with this symptom ("ไข้ 1 วัน น้ำมูก 14 วัน" is 14 days
     * of a runny nose), else the first length in the chief complaint, else in the history. Null when none is written.
     *
     * @param  ?string  $symptom  pattern of the symptom asked about
     * @return ?array{days: float, text: string}
     */
    public function duration(?string $symptom = null): ?array
    {
        foreach ($symptom === null ? [] : $this->history() as $text) {
            foreach (preg_split('/[,;\n]/u', (string) $text) ?: [] as $clause) {
                if (preg_match($symptom, $clause, $m, PREG_OFFSET_CAPTURE) === 1) {
                    $found = self::lengthBeside($clause, $m[0][1]) ?? self::length($clause);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }
        }

        return self::length((string) $this->cc) ?? self::length((string) $this->hpi);
    }

    /**
     * The length that belongs to the symptom at $at: the one after it ("น้ำมูก 14 วัน"), or the "3 เดือนก่อนมา…" that opens
     * its sentence when that stands closer.
     *
     * @return ?array{days: float, text: string}
     */
    private static function lengthBeside(string $clause, int $at): ?array
    {
        $before = substr($clause, 0, $at);
        $after  = substr($clause, $at);
        if (preg_match_all(self::LENGTH.'iu', $after, $m, PREG_OFFSET_CAPTURE) > 0) {
            $gapAfter = $m[0][0][1];
        }
        $opening = preg_match_all(substr(self::LENGTH, 0, -1).'\s*(?:ก่อน\s?(?:มา)?(?:\s?รพ\.?)?|PTA)/iu', $before, $m, PREG_OFFSET_CAPTURE) > 0 ? end($m[0]) : null;

        return $opening !== null && $at - $opening[1] - strlen($opening[0]) < ($gapAfter ?? PHP_INT_MAX)
            ? self::length($opening[0])
            : self::length($after);
    }

    /** @return ?array{days: float, text: string} the first length of time in the text; "over 10 days" is more than 10 */
    private static function length(string $text): ?array
    {
        if (preg_match(self::LENGTH.'iu', $text, $m) !== 1) {
            return null;
        }
        $days = (float) $m[2] * (($m[3] ?? '') !== '' ? 1 : (($m[4] ?? '') !== '' ? 7 : 30));

        return ['days' => $days + ($m[1] === '' ? 0 : 1), 'text' => trim($m[0])];
    }

    /** @return list<string> the names of the antibiotics that match */
    public function antibioticsLike(string $pattern): array
    {
        return array_values(array_filter(array_column($this->antibiotics(), 'name'), fn (string $n) => preg_match($pattern, $n) === 1));
    }

    private static function like(array $codes, array $prefixes): array
    {
        return array_values(array_filter($codes, function (string $code) use ($prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($code, $prefix)) {
                    return true;
                }
            }

            return false;
        }));
    }
}
