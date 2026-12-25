<?php

namespace App\Criteria;

/**
 * What the system proposes about one case (CONTEXT.md: ผลประเมินตามเกณฑ์), with everything it was decided on. A
 * proposal only: the pharmacist's verdict (CaseReview) is separate, and neither moves a KPI figure.
 */
final readonly class Assessment
{
    public const NOT_MET      = 'not_met';
    public const BORDERLINE   = 'borderline';
    public const INSUFFICIENT = 'insufficient';
    public const MEETS        = 'meets';
    public const NOT_ASSESSED = 'not_assessed';
    /** HOSxP would not give the notes of this visit. */
    public const UNREADABLE   = 'unreadable';

    /** In the order the list shows them: what most needs a look comes first. */
    public const LABELS = [
        self::NOT_MET      => 'ไม่เข้าเกณฑ์',
        self::BORDERLINE   => 'ก้ำกึ่ง',
        self::INSUFFICIENT => 'ข้อมูลไม่พอ',
        self::MEETS        => 'เข้าเกณฑ์',
        self::NOT_ASSESSED => 'ไม่ได้ประเมิน',
        self::UNREADABLE   => 'ประเมินไม่ได้',
    ];

    /**
     * @param  string  $summary  a few words for the list
     * @param  string  $reason  one sentence for the window
     * @param  ?string  $group  key of the disease group that decided (RespiratoryCriteria::GROUPS)
     * @param  list<Finding>  $findings
     * @param  ?array{int, int}  $score  lowest and highest possible score, where the criteria are a score
     * @param  list<array{kind: string, text: string}>  $flags  kind: warning | risk | no_risk | info
     * @param  list<Assessment>  $others  the visit's other disease groups, which did not decide
     */
    public function __construct(
        public string $result,
        public string $summary,
        public string $reason,
        public ?string $group = null,
        public ?string $rule = null,
        public array $findings = [],
        public ?array $score = null,
        public array $flags = [],
        public array $others = [],
    ) {}

    public function label(): string
    {
        return self::LABELS[$this->result];
    }

    /** @return list<string> every disease group of the visit, the deciding one first */
    public function groups(): array
    {
        return array_values(array_filter([$this->group, ...array_map(fn (self $other) => $other->group, $this->others)]));
    }

    /** @param  array<string, mixed>  $changes */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
