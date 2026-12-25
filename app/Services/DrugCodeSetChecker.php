<?php

namespace App\Services;

/**
 * Warns a pharmacist about drugs that look wrong in an antibiotic drug code set (CONTEXT.md: ชุดรหัสยา). It only
 * warns: the pharmacist decides, and a drug they chose to keep is not raised again.
 *
 * It reads the drug's own names and categories, never HOSxP's `antibiotic` flag, which HOSxP sets on every drug a
 * hospital ever put in its antibiotic list (an antifungal and a steroid inhaler included). The rules are
 * hospital-neutral: no drug code is written here.
 */
class DrugCodeSetChecker
{
    /** In the set, but not an antibiotic (an antifungal, antiviral, anthelmintic, antimalarial or a steroid). */
    public const NOT_ANTIBIOTIC = 'not_antibiotic';

    /** In the set, a real antibiotic, but for the eye, ear or skin: a different use from what the KPIs measure. */
    public const TOPICAL = 'topical';

    /** An antibiotic for the whole body that is in use but missing from the set, so it is never counted. */
    public const MISSING = 'missing';

    /** The sets this checks: both hold antibiotics. */
    private const SETS = ['antibiotic', 'antibiotic_fresh_wound'];

    /**
     * Antibacterial ingredients. Word beginnings ("cef" finds cefalexin, not a word that merely contains it) and
     * the endings the antibiotic families share ("-cillin", "-floxacin", "-mycin", "-cycline", "-nidazole", "-penem").
     */
    private const ANTIBACTERIAL = '/(?<![a-z])(amoxi|cef|ceph|clindamycin|lincomycin|amikacin|vancomycin|teicoplanin|'
        .'co-?trimoxazole|sulfamethoxazole|trimethoprim|nitrofurantoin|fosfomycin|colistin|polymyxin|chloramphenicol|augmentin|unasyn|fusidic|'
        .'mupirocin|dapsone)|cillin|floxacin|mycin|micin|cycline|nidazole|penem|bactam/i';

    /** Category words HOSxP uses for antibacterials. */
    private const ANTIBACTERIAL_CATEGORY = '/antibiotic|antibacterial|penicillin|cephalosporin|quinolone|macrolide|aminoglycoside|carbapenem/i';

    /** Not antibacterial, whatever HOSxP's category says (it files amphotericin B under antibiotics). */
    private const NOT_ANTIBACTERIAL = '/(conazole|fungin|nystatin|amphotericin|griseofulvin|terbinafine|flucytosine|aciclovir|acyclovir|valaciclovir|'
        .'valacyclovir|famciclovir|oseltamivir|tenofovir|efavirenz|emtricitabine|lamivudine|zidovudine|ritonavir|lopinavir|teevir|bendazole|'
        .'praziquantel|niclosamide|ivermectin|pyrantel|chloroquine|primaquine|pyrimethamine|artesunate|artemether|mefloquine|budesonide|'
        .'fluticasone|beclomethasone|prednisolone|dexamethasone)/i';

    private const NOT_ANTIBACTERIAL_CATEGORY = '/antifungal|antiviral|anthelmint|antimalarial|antiprotozoal|corticosteroid|steroid|other anti.?infective|vaccine/i';

    /** Tuberculosis drugs: antibiotics, but deliberately outside the antibiotic KPIs. */
    private const TUBERCULOSIS = '/(?<![a-z])(rifampicin|rifampin|rifabutin|isoniazid|ethambutol|pyrazinamide|streptomycin|rifafour|kanamycin)|antimycobacterial|tb drugs/i';

    /**
     * The eye or ear. HOSxP names mark them "(ตา)", "(หู)", "หยอดตา", "ป้ายตา", "ยาหู"; a bare "ตา" or "หู" is not
     * enough, since it sits inside ordinary names (เซฟตาซิดีม, วิตามิน).
     */
    private const EYE_EAR = '/\b(eye|ear)\b|\(\s*(ตา|หู)\s*\)|(หยอด|ป้าย|ยา)\s*(ตา|หู)|ophthal|\botic\b/i';

    /** The eye, ear or skin: by name or by form. */
    private const TOPICAL_NAME = '/topical|cream|ointment|\boint\b|\bgel\b|lotion|\bvag|เหน็บ|silver sulfadiazine|mupirocin|fusidic/i';

    public function checks(string $setKey): bool
    {
        return in_array($setKey, self::SETS, true);
    }

    /**
     * @param  list<array<string, mixed>>  $catalog  the hospital's drug list (RduQueryService::drugCatalog())
     * @param  list<string>  $setCodes  the codes the set holds now
     * @param  list<string>  $keptCodes  codes a pharmacist chose to leave as they are
     * @return list<array{code: string, kind: string, name: string, reason: string, active: bool}>
     */
    public function findings(string $setKey, array $catalog, array $setCodes, array $keptCodes = []): array
    {
        if (! $this->checks($setKey)) {
            return [];
        }

        $inSet = array_flip(array_map('strval', $setCodes));
        $kept  = array_flip(array_map('strval', $keptCodes));
        $out   = [];

        foreach ($catalog as $drug) {
            $code = (string) $drug['icode'];
            if (isset($kept[$code])) {
                continue;
            }

            $kind = $this->kind($drug, isset($inSet[$code]));
            if ($kind !== null) {
                $out[] = [
                    'code'   => $code,
                    'kind'   => $kind,
                    'name'   => $this->title($drug),
                    'reason' => $this->reason($kind),
                    'active' => (bool) ($drug['active'] ?? true),
                ];
            }
        }

        return $out;
    }

    /**
     * Whether a drug of the antibiotic set is an antibiotic taken or injected, not a drop, an ointment or something that is
     * no antibiotic at all. A name these rules do not know counts as one: a pharmacist put it in the set.
     *
     * @param  array<string, mixed>  $drug  a drug of the catalogue
     */
    public function isSystemicAntibiotic(array $drug): bool
    {
        return ! $this->isNotAntibacterial($drug) && ! $this->isTopical($drug);
    }

    private function kind(array $drug, bool $inSet): ?string
    {
        $names    = $this->names($drug);
        $category = $this->category($drug);

        $notAntibacterial = $this->isNotAntibacterial($drug);
        $antibacterial    = ! $notAntibacterial && (preg_match(self::ANTIBACTERIAL, $names) === 1 || preg_match(self::ANTIBACTERIAL_CATEGORY, $category) === 1);

        if ($inSet) {
            if ($notAntibacterial) {
                return self::NOT_ANTIBIOTIC;
            }

            return $antibacterial && preg_match(self::EYE_EAR, $this->where($drug)) === 1 ? self::TOPICAL : null;
        }

        // Offered to add only when it is in use, works on the whole body, and is not a tuberculosis drug.
        if ($antibacterial && ($drug['active'] ?? true) && ! $this->isTopical($drug) && preg_match(self::TUBERCULOSIS, $names.' '.$category) !== 1) {
            return self::MISSING;
        }

        return null;
    }

    /**
     * An ingredient that is plainly not antibacterial wins over HOSxP's category (amphotericin B is filed as an antibiotic),
     * unless the name also holds an antibacterial (neomycin with dexamethasone is still an antibiotic).
     */
    private function isNotAntibacterial(array $drug): bool
    {
        $names = $this->names($drug);

        return preg_match(self::ANTIBACTERIAL, $names) !== 1
            && (preg_match(self::NOT_ANTIBACTERIAL, $names) === 1 || preg_match(self::NOT_ANTIBACTERIAL_CATEGORY, $this->category($drug)) === 1);
    }

    private function isTopical(array $drug): bool
    {
        return preg_match(self::EYE_EAR, $this->where($drug)) === 1 || preg_match(self::TOPICAL_NAME, $this->where($drug)) === 1;
    }

    private function category(array $drug): string
    {
        return trim(($drug['drugcategory'] ?? '').' '.($drug['therapeuticgroup'] ?? ''));
    }

    /** The words that say where the drug is used: its name, category and form. */
    private function where(array $drug): string
    {
        return $this->title($drug).' '.$this->category($drug).' '.($drug['dosageform'] ?? '');
    }

    /** Names that say what the drug is: its trade name and generic name (a generic name of "ยกเลิก…" only marks a cancelled code). */
    private function names(array $drug): string
    {
        return ($drug['name'] ?? '').' '.str_replace('ยกเลิก', '', (string) ($drug['generic_name'] ?? ''));
    }

    private function title(array $drug): string
    {
        return trim(($drug['name'] ?? '').' '.($drug['strength'] ?? '').' '.($drug['units'] ?? ''));
    }

    private function reason(string $kind): string
    {
        return match ($kind) {
            self::NOT_ANTIBIOTIC => 'ไม่ใช่ยาปฏิชีวนะ (ยาต้านเชื้อรา ไวรัส พยาธิ มาลาเรีย หรือสเตียรอยด์) แต่อยู่ในชุด จึงถูกนับเป็นการใช้ยาปฏิชีวนะ',
            self::TOPICAL        => 'ยาปฏิชีวนะชนิดหยอดหรือป้ายตา/หู ใช้ต่างจากยาที่ตัวชี้วัดต้องการวัด',
            self::MISSING        => 'ยาปฏิชีวนะที่ยังใช้อยู่ แต่ไม่อยู่ในชุด จึงไม่ถูกนับ',
        };
    }
}
