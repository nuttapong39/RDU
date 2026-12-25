<?php

return [
    // The release this install is on: a VERSION file at the project root (written by the packaged build) or
    // RDU_VERSION. Empty on a dev machine or a git-based deploy, which turns the new-version notice off.
    'version' => trim((string) (env('RDU_VERSION') ?: (is_file(base_path('VERSION')) ? file_get_contents(base_path('VERSION')) : ''))),

    // The Thai release notes shipped with each version (ReleaseNotesService). Inside resources/ so the packaged build
    // carries them; docs/ is not part of the package.
    'releases_path' => resource_path('releases'),

    // Looks for a newer GitHub Release now and then and tells admins (ADR 0005: no in-app update button). The request
    // is a bare GET with a generic User-Agent; it carries nothing about the hospital.
    'update_check' => [
        'enabled'   => (bool) env('RDU_UPDATE_CHECK', true),
        'repo'      => env('RDU_UPDATE_REPO', 'nuttapong39/RDU'),
        'ttl'       => 60 * 60 * 12,   // seconds between checks
        'retry_ttl' => 60 * 60,        // after a failure (offline, rate limit)
    ],

    // ทะเบียนการติดตั้ง (ADR 0007). `url` is the receiver beside the install guide (set it empty = nothing is sent).
    // `read_key` is set in .env on the distributor's install only; it turns on the list of hospitals there.
    'registry' => [
        'url'          => env('RDU_REGISTRY_URL', 'https://ckhospital.net/project/RDU/rdu-registry.php'),
        'read_key'     => env('RDU_REGISTRY_KEY', ''),
        'active_hours' => 24,
        'cache_ttl'    => 60 * 60 * 2,   // seconds between reads of the list
    ],

    // การเข้าสู่ระบบด้วย Provider ID (ADR 0008): the ministry's servers. Each hospital's own registration is filled in on
    // the settings page (ProviderIdSettings); no secret belongs here.
    'provider_id' => [
        'prd' => ['health' => 'https://moph.id.th', 'provider' => 'https://provider.id.th'],
        'uat' => ['health' => 'https://uat-moph.id.th', 'provider' => 'https://uat-provider.id.th'],
    ],

    // LEGACY. Admins now live in the system_admins table (ADR 0006, chosen in the setup wizard). An install made before
    // the wizard keeps its admins here: SetupState imports them once on first use and then ignores this list.
    // The default stays 'nuttapong' only because Chiang Klang's production .env never defined the key and relied on it.
    // A new install must define it EMPTY (.env.example and the installer do), or it would start with that admin.
    'settings_admins' => array_values(array_filter(array_map(
        fn ($u) => strtolower(trim($u)),
        explode(',', (string) env('SETTINGS_ADMIN_USERNAMES', 'nuttapong'))
    ))),

    // HOSxP tables the system reads, for the setup wizard's permission check (SetupHosxpAccessTest keeps this list in
    // step with the SQL in app/Queries). `scope` says what stops working when the read-only user cannot SELECT it.
    'hosxp_tables' => [
        'patient'               => 'ตัวชี้วัดทุกตัว',
        'ovst'                  => 'ตัวชี้วัดผู้ป่วยนอก',
        'ovstdiag'              => 'ตัวชี้วัดผู้ป่วยนอก (รหัสโรค ICD-10)',
        'opitemrece'            => 'ตัวชี้วัดทุกตัว (รายการยาที่จ่าย)',
        'drugitems'             => 'ตัวชี้วัดทุกตัว และหน้าตั้งค่ารหัสยา',
        'doctor'                => 'ตัวชี้วัดทุกตัว (รายแพทย์)',
        'spclty'                => 'ตัวชี้วัดส่วนใหญ่ (รายละเอียดรายวิสิต)',
        'pttype'                => 'ตัวชี้วัดส่วนใหญ่ (รายละเอียดรายวิสิต)',
        'kskdepartment'         => 'ตัวชี้วัดส่วนใหญ่ (ห้องตรวจ)',
        'ipt'                   => 'KPI03 (คลอดปกติ) และเกณฑ์ของ KPI04 (ประวัตินอน รพ.)',
        'an_stat'               => 'KPI03 (คลอดปกติ)',
        'ward'                  => 'KPI03 (หอผู้ป่วย)',
        'lab_order'             => 'KPI10 (ผล eGFR)',
        'lab_head'              => 'KPI10 (ผล eGFR)',
        'lab_items'             => 'KPI10 (ตั้งค่ารหัสแล็บ eGFR)',
        'icd101'                => 'ชื่อโรคในหน้ารายละเอียด',
        'opdscreen_cc_list'     => 'KPI01 (อาการสำคัญ) และเกณฑ์ของ KPI04',
        'patient_history_hpi'   => 'KPI01 (ประวัติการเจ็บป่วย) และเกณฑ์ของ KPI04',
        'opdscreen'             => 'รายละเอียดเคส (PE, สัญญาณชีพ, PMH) และเกณฑ์ของ KPI04',
        'opd_allergy'           => 'รายละเอียดเคส (ประวัติแพ้ยา) และเกณฑ์ของ KPI04',
        'drugusage'             => 'รายละเอียดเคส (วิธีใช้ยา) และเกณฑ์ของ KPI04 (จำนวนวัน)',
        'officer'               => 'การเข้าสู่ระบบด้วยบัญชี HOSxP และรายชื่อผู้ดูแลระบบ',
    ],

    // KPIs whose cases are judged against clinical criteria on the case pages (docs/plans/kpi04-criteria-assessment.md).
    // The pages call the criteria a draft until `approved_on` holds the day this hospital's doctors or RDU committee
    // approved them (YYYY-MM-DD, set in .env).
    'criteria' => [
        'KPI04' => ['approved_on' => env('RDU_KPI04_CRITERIA_APPROVED_ON')],
    ],

    // KPIs whose HOSxP query is implemented (not a stub). These always use HOSxP; every other KPI
    // falls back to its HDC whole-year figure when one is linked (see HdcDataService::MAPPING).
    'hosxp_kpis' => ['KPI01', 'KPI02', 'KPI03', 'KPI04', 'KPI05', 'KPI07', 'KPI08', 'KPI09', 'KPI10', 'KPI11', 'KPI12', 'KPI13'],

    // The drug each KPI judges (CONTEXT.md: กลุ่มยาของตัวชี้วัด) and the wording the KPI page uses for it.
    // KPIs not listed in `kpi_drug_group` use `antibiotic`. Read through RduIndicator::drugGroup().
    'drug_groups' => [
        'antibiotic' => [
            'name'         => 'ยาปฏิชีวนะ',
            'short'        => 'ATB',
            'received'     => 'ได้ยาปฏิชีวนะ',
            'not_received' => 'ไม่ได้ยาปฏิชีวนะ',
            'cost'         => 'มูลค่า ATB (บาท)',
            'doctor_rate'  => 'อัตราการสั่งยาปฏิชีวนะรายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยาปฏิชีวนะที่สั่งจ่าย',
        ],
        // Every KPI12 visit already got at least one RAS drug, so the "not counted" side is "1 ชนิด", not "ไม่ได้ยา".
        'ras' => [
            'name'         => 'ยากลุ่ม RAS blockade',
            'short'        => 'RAS ≥2 ชนิด',
            'received'     => 'ได้ RAS ≥ 2 ชนิด',
            'not_received' => 'ได้ RAS 1 ชนิด',
            'cost'         => 'มูลค่ายา RAS (บาท)',
            'doctor_rate'  => 'อัตราการสั่ง RAS blockade ≥ 2 ชนิดรายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยา RAS ที่สั่งจ่าย (visit ที่ได้ ≥ 2 ชนิด)',
        ],
        // KPI08 is "higher is better": getting the drug is the good outcome.
        'ics' => [
            'name'         => 'ยา Inhaled Corticosteroid (ICS)',
            'short'        => 'ICS',
            'received'     => 'ได้ ICS',
            'not_received' => 'ไม่ได้ ICS',
            'cost'         => 'มูลค่ายา ICS (บาท)',
            'doctor_rate'  => 'อัตราการสั่ง ICS รายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยา ICS ที่สั่งจ่าย',
        ],
        // KPI07 counts drug items (icodes), so the wording says "รายการ", not "ชนิด" (CONTEXT.md: NSAIDs ซ้ำซ้อน).
        'nsaid' => [
            'name'         => 'ยากลุ่ม NSAIDs',
            'short'        => 'NSAIDs ≥2 รายการ',
            'received'     => 'ได้ NSAIDs ≥ 2 รายการ',
            'not_received' => 'ได้ NSAIDs 1 รายการ',
            'cost'         => 'มูลค่ายา NSAIDs (บาท)',
            'doctor_rate'  => 'อัตราการสั่ง NSAIDs ซ้ำซ้อนรายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยา NSAIDs ที่สั่งจ่าย (visit ที่ได้ ≥ 2 รายการ)',
        ],
        // KPI09: same NSAID list as KPI07, but the numerator is getting any NSAID at all (CONTEXT.md:
        // ผู้ป่วยโรคไตเรื้อรังระดับ 3 ขึ้นไปที่ได้ NSAIDs).
        'nsaid_ckd' => [
            'name'         => 'ยากลุ่ม NSAIDs',
            'short'        => 'NSAIDs',
            'received'     => 'ได้ NSAIDs',
            'not_received' => 'ไม่ได้ NSAIDs',
            'cost'         => 'มูลค่ายา NSAIDs (บาท)',
            'doctor_rate'  => 'อัตราการสั่ง NSAIDs ในผู้ป่วยโรคไตเรื้อรังรายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยา NSAIDs ที่สั่งจ่าย',
        ],
        // KPI10 is "higher is better": getting metformin is the good outcome (CONTEXT.md: ผู้ป่วยเบาหวานชนิดที่ 2
        // ที่ใช้ Metformin โดยไม่มีข้อห้ามใช้).
        'metformin' => [
            'name'         => 'ยา Metformin',
            'short'        => 'Metformin',
            'received'     => 'ได้ Metformin',
            'not_received' => 'ไม่ได้ Metformin',
            'cost'         => 'มูลค่ายา Metformin (บาท)',
            'doctor_rate'  => 'อัตราการสั่ง Metformin ในผู้ป่วยเบาหวานชนิดที่ 2 รายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยา Metformin ที่สั่งจ่าย',
        ],
        // KPI11: Cetirizine syrup and tablet (CONTEXT.md: เด็กติดเชื้อทางเดินหายใจที่ได้ยาแก้แพ้ชนิด non-sedating).
        'antihistamine' => [
            'name'         => 'ยาแก้แพ้ชนิด non-sedating',
            'short'        => 'non-sedating',
            'received'     => 'ได้ยาแก้แพ้ non-sedating',
            'not_received' => 'ไม่ได้ยาแก้แพ้ non-sedating',
            'cost'         => 'มูลค่ายาแก้แพ้ non-sedating (บาท)',
            'doctor_rate'  => 'อัตราการสั่งยาแก้แพ้ชนิด non-sedating ในเด็กติดเชื้อทางเดินหายใจรายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยาแก้แพ้ชนิด non-sedating ที่สั่งจ่าย',
        ],
        // KPI13: Diazepam tablets and injection (CONTEXT.md: ผู้สูงอายุที่ได้ยากลุ่ม Long-acting Benzodiazepine).
        'long_acting_bzd' => [
            'name'         => 'ยากลุ่ม Long-acting Benzodiazepine',
            'short'        => 'Long-acting BZD',
            'received'     => 'ได้ Long-acting BZD',
            'not_received' => 'ไม่ได้ Long-acting BZD',
            'cost'         => 'มูลค่ายา Long-acting BZD (บาท)',
            'doctor_rate'  => 'อัตราการสั่งยากลุ่ม Long-acting Benzodiazepine ในผู้สูงอายุรายแพทย์ผู้ตรวจ',
            'usage'        => 'สัดส่วนยา Long-acting BZD ที่สั่งจ่าย',
        ],
    ],
    'kpi_drug_group' => [
        'KPI07' => 'nsaid',
        'KPI08' => 'ics',
        'KPI09' => 'nsaid_ckd',
        'KPI10' => 'metformin',
        'KPI11' => 'antihistamine',
        'KPI12' => 'ras',
        'KPI13' => 'long_acting_bzd',
    ],

    // KPIs whose numerator is the cases that did NOT get the KPI's drug (KPI03: deliveries without an
    // antibiotic). Every other KPI's numerator is the cases that got it. Read through
    // RduIndicator::numeratorIsDrugReceived().
    'numerator_without_drug' => ['KPI03'],

    // What one denominator case is (CONTEXT.md: ผู้ป่วยโรคหืดที่ได้ ICS). `additive` = a period's count is
    // the sum of its months' counts; false (patients seen in several months) means a quarter or a
    // year-to-date figure must be counted over its whole date range. KPIs not listed in `kpi_count_unit`
    // count visits. Read through RduIndicator::countUnit().
    'count_units' => [
        'visit'   => ['name' => 'visit',   'title' => 'VISIT',   'counter' => 'ครั้ง', 'additive' => true],
        'patient' => ['name' => 'ผู้ป่วย', 'title' => 'ผู้ป่วย', 'counter' => 'ราย',  'additive' => false],
    ],
    'kpi_count_unit' => [
        'KPI08' => 'patient',
        'KPI09' => 'patient',
        'KPI10' => 'patient',
    ],

    // Short labels for the narrow sidebar, where the full indicator name (50–115 characters) cannot fit.
    // Keep each under ~42 characters so it wraps to at most two lines. A KPI not listed here falls back
    // to its full name. Read through RduIndicator::shortName(); the full name stays in the tooltip.
    'kpi_short_names' => [
        'KPI01' => 'ยาปฏิชีวนะ: แผลอุบัติเหตุทุกชนิด',
        'KPI02' => 'ยาปฏิชีวนะ: แผลสดอุบัติเหตุ',
        'KPI03' => 'ยาปฏิชีวนะ: หญิงคลอดปกติครบกำหนด',
        'KPI04' => 'ยาปฏิชีวนะ: URI/หลอดลมอักเสบเฉียบพลัน',
        'KPI05' => 'ยาปฏิชีวนะ: อุจจาระร่วงเฉียบพลัน',
        'KPI07' => 'NSAIDs ซ้ำซ้อนในผู้ป่วยนอก',
        'KPI08' => 'โรคหืดที่ได้ Inhaled Corticosteroid',
        'KPI09' => 'CKD ระดับ 3+ ที่ได้ NSAIDs',
        'KPI10' => 'เบาหวานที่ใช้ Metformin',
        'KPI11' => 'เด็กติดเชื้อหายใจ ได้ยาน้ำ non-sedating',
        'KPI12' => 'ความดันฯ ที่ได้ RAS Blockade 2 ชนิด',
        'KPI13' => 'สูงอายุที่ใช้ Long-acting Benzodiazepine',
    ],

    // MOPH Open Data (HDC) — comparison modal, and the stand-in result for KPIs listed above as not yet on HOSxP
    'hdc' => [
        'base_url'  => env('HDC_BASE_URL', 'https://opendata.moph.go.th/api'),
        'cache_ttl' => (int) env('HDC_CACHE_TTL', 21600), // seconds; HDC processes once a day
        'timeout'   => (int) env('HDC_TIMEOUT', 15),
    ],
];
