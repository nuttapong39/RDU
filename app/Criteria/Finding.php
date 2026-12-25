<?php

namespace App\Criteria;

/** One line of the criteria for one visit: was it found, and the words it was read from. */
final readonly class Finding
{
    public const YES     = 'yes';
    public const NO      = 'no';
    /** Written, but it does not settle the question (it contradicts itself, or is too vague). */
    public const UNCLEAR = 'unclear';
    /** Not written down: never the same as "no". */
    public const MISSING = 'missing';
    /** A fact that is shown but is neither for nor against (the age). */
    public const FACT    = 'fact';

    /** @param  ?string  $points  what it adds to a score, as shown ("+1", "0–1") */
    public function __construct(
        public string $label,
        public string $state,
        public ?string $evidence = null,
        public ?string $points = null,
    ) {}

    public function is(string ...$states): bool
    {
        return in_array($this->state, $states, true);
    }

    /** The lowest and highest this can add to a score of one point. @return array{int, int} */
    public function range(): array
    {
        return match ($this->state) {
            self::YES => [1, 1],
            self::NO  => [0, 0],
            default   => [0, 1],
        };
    }
}
