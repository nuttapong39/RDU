<?php

namespace App\Criteria;

/**
 * Looks for a sign in what was typed, in Thai or English, and tells "found" from "denied" from "never mentioned". Plain
 * word rules run here on the hospital's own server: no note is sent anywhere (docs/adr/0010).
 */
final class NoteReader
{
    /**
     * A denial standing right before the word. English denies up to the next comma ("no seen exudative tonsil"). Thai
     * denies only the word it is attached to ("ไม่ไข้ ไอ" denies the fever, not the cough), or a list joined by
     * หรือ, / or + ("ไม่มีน้ำหรือหนองไหล").
     */
    private const DENIED_EN = '/\b(no|not|without|denie[sd]|deny|neg|negative)\b(?!.*\b(but|with)\b)[^,;:.\n]{0,28}$/iu';
    private const DENIED_TH = '/(ไม่|ปฏิเสธ)(ค่อย)?(มี|ได้|พบ|เห็น)?(อาการ|ประวัติ|น้ำ)?\s?([^\s,;]{0,16}\s?(หรือ|และ|\/|\+)\s?)*$/u';

    /** ปฏิเสธ denies the whole list of symptoms that follows it: "ปฏิเสธไข้ ไอ น้ำมูก". */
    private const DENIED_LIST = '/ปฏิเสธ(?:อาการ|มี)?\s?(?:(?:ไข้|ไอ|น้ำมูก|เสมหะ|เจ็บคอ|คัดจมูก|หอบ|เหนื่อย|ปวด[^\s,;]*|หูอื้อ)\s+)*$/u';

    /** A denial inside the words found: "แก้วหูไม่โป่ง", "tonsil not enlarged". */
    private const DENIED_WITHIN = '/ไม่|\b(?:no|not|non)\b/iu';

    /** A denial standing after the word: "LN not palpable", "exudate : no", "หนอง ไม่มี" — but not "ไอ ไม่มีไข้", which denies the fever. */
    private const DENIED_AFTER = '/^\s*(?:[:=]\s*(?:no|not|neg|negative)\b|(?:not|non|negative)\b|impalp|\(-\)|-\s*$|(?:ไม่มี|ไม่พบ|ไม่โต)(?=[\s,.;]|$))/iu';

    /** "+- pus": the doctor was not sure, so neither is this. */
    private const DOUBTED = '/(?:\+\s?\/?\s?-|±)[^,;.\n]{0,14}$/u';

    /** Characters of context kept each side of the word when it is shown. */
    private const CONTEXT = 26;

    /**
     * @param  list<?string>  $texts
     * @param  string  $pattern  what to look for
     * @param  ?string  $skip  a match is ignored when its own clause matches this
     * @return array{state: string, evidence: ?string}  Finding::YES, NO, UNCLEAR (said both ways, or doubted) or MISSING
     */
    public static function look(array $texts, string $pattern, ?string $skip = null): array
    {
        $yes = $no = $doubted = null;
        foreach ($texts as $text) {
            $text = (string) $text;
            if ($text === '' || ! preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches[0] as [$word, $at]) {
                $before = self::clauseBefore(substr($text, 0, $at));
                $after  = self::clauseAfter(substr($text, $at + strlen($word)));
                if ($skip !== null && preg_match($skip, $before.$word.$after) === 1) {
                    continue;
                }
                $passage = self::passage($before, $word, $after);
                if (preg_match(self::DOUBTED, $before) === 1) {
                    $doubted ??= $passage;
                } elseif (self::denied($before, $word, $after)) {
                    $no ??= $passage;
                } else {
                    $yes ??= $passage;
                }
            }
        }

        return match (true) {
            $yes !== null && $no !== null => ['state' => Finding::UNCLEAR, 'evidence' => $yes.' / '.$no],
            $yes !== null                 => ['state' => Finding::YES, 'evidence' => $yes],
            $doubted !== null             => ['state' => Finding::UNCLEAR, 'evidence' => $doubted],
            $no !== null                  => ['state' => Finding::NO, 'evidence' => $no],
            default                       => ['state' => Finding::MISSING, 'evidence' => null],
        };
    }

    /** The first thing that matches, whether or not it is denied; null when nothing does. */
    public static function mention(array $texts, string $pattern): ?string
    {
        $seen = self::look($texts, $pattern);

        return $seen['evidence'];
    }

    private static function denied(string $before, string $word, string $after): bool
    {
        return preg_match(self::DENIED_WITHIN, $word) === 1
            || preg_match(self::DENIED_EN, $before) === 1
            || preg_match(self::DENIED_LIST, $before) === 1
            || preg_match(self::DENIED_TH, $before) === 1
            || preg_match(self::DENIED_AFTER, $after) === 1;
    }

    /** What stands before the word in the same clause: back to a comma, semicolon or line end. */
    private static function clauseBefore(string $text): string
    {
        return preg_match('/[^,;\n\r]*$/u', $text, $m) === 1 ? $m[0] : '';
    }

    private static function clauseAfter(string $text): string
    {
        return preg_match('/^[^,;\n\r]*/u', $text, $m) === 1 ? $m[0] : '';
    }

    /** The word with a little of what surrounds it, cut at spaces so that no word is shown in half. */
    private static function passage(string $before, string $word, string $after): string
    {
        $lead = mb_substr($before, -self::CONTEXT);
        if (mb_strlen($before) > self::CONTEXT && ($cut = mb_strpos($lead, ' ')) !== false) {
            $lead = mb_substr($lead, $cut + 1);
        }
        $tail = mb_substr($after, 0, self::CONTEXT);
        if (mb_strlen($after) > self::CONTEXT && ($cut = mb_strrpos($tail, ' ')) !== false) {
            $tail = mb_substr($tail, 0, $cut);
        }

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $lead.$word.$tail)), 0, 80);
    }
}
