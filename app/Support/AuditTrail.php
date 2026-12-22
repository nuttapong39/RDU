<?php

namespace App\Support;

/**
 * How the history page (/admin/history) reads `audit_logs`: a Thai topic and action for every code the app records,
 * and a short line of what changed. Never shows a secret: a value under a key that looks like one is hidden, though
 * the callers already keep keys and passwords out of the log.
 */
class AuditTrail
{
    /** Topic => [label, action prefixes before the dot]. */
    public const TOPICS = [
        'cases'    => ['เคสที่ต้องทบทวน', ['case_list', 'case', 'case_review', 'case_reviewer']],
        'plans'    => ['แผนแก้ไข', ['improvement_plan']],
        'drugs'    => ['ชุดรหัสยาและตัวชี้วัด', ['drug_code_set', 'drug_code_editor', 'kpi']],
        'moph'     => ['MOPH ALERT', ['moph_alert']],
        'provider' => ['Provider ID', ['provider_id']],
        'facility' => ['ข้อมูลสถานบริการและฟอนต์', ['facility', 'font_config']],
        'database' => ['ฐานข้อมูล HOSxP', ['db_config']],
        'setup'    => ['การติดตั้งระบบ', ['setup']],
    ];

    public const ACTIONS = [
        'case_list.view'          => 'เปิดรายชื่อเคส',
        'case.view'               => 'เปิดรายละเอียดเคส',
        'case_review.save'        => 'บันทึกผลทบทวนเคส',
        'case_reviewer.grant'     => 'ให้สิทธิ์ผู้ทบทวนเคส',
        'case_reviewer.revoke'    => 'ถอนสิทธิ์ผู้ทบทวนเคส',
        'improvement_plan.create' => 'สร้างแผนแก้ไข',
        'improvement_plan.update' => 'แก้ไขแผนแก้ไข',
        'drug_code_set.update'     => 'แก้ชุดรหัสยา',
        'drug_code_set.check_keep' => 'เลือกคงรหัสยาไว้ในชุด',
        'drug_code_editor.grant'   => 'ให้สิทธิ์ผู้ตั้งค่ารหัสยา',
        'drug_code_editor.revoke'  => 'ถอนสิทธิ์ผู้ตั้งค่ารหัสยา',
        'kpi.active'               => 'เปิด/ปิดตัวชี้วัด',
        'moph_alert.update'        => 'แก้ตั้งค่า MOPH ALERT',
        'moph_alert.test'          => 'ส่งข้อความทดสอบ MOPH ALERT',
        'moph_alert.sent'          => 'ส่งข้อความ MOPH ALERT ประจำเดือน',
        'moph_alert.failed'        => 'ส่งข้อความ MOPH ALERT ไม่สำเร็จ',
        'provider_id.update'       => 'แก้ตั้งค่า Provider ID',
        'facility.update'          => 'แก้ข้อมูลสถานบริการ',
        'font_config.update'       => 'แก้ฟอนต์',
        'db_config.update'         => 'แก้การเชื่อมต่อฐานข้อมูล HOSxP',
        'setup.admins'             => 'ตั้งผู้ดูแลระบบ',
        'setup.finish'             => 'ตั้งค่าระบบเสร็จ',
    ];

    private const HIDDEN_KEY = '/password|secret|token|api_?key|client_?key|encrypted/i';

    public static function topicLabel(string $action): string
    {
        $prefix = strstr($action, '.', true) ?: $action;
        foreach (self::TOPICS as [$label, $prefixes]) {
            if (in_array($prefix, $prefixes, true)) {
                return $label;
            }
        }

        return $prefix;
    }

    /** A code the app does not know yet is shown as it is, never hidden. */
    public static function actionLabel(string $action): string
    {
        return self::ACTIONS[$action] ?? $action;
    }

    /** @return list<string> action prefixes of one topic, [] for an unknown topic */
    public static function prefixes(string $topic): array
    {
        return self::TOPICS[$topic][1] ?? [];
    }

    /** @return list<string> one "name: value" per recorded field, "name: old → new" when it changed */
    public static function details(?array $old, ?array $new): array
    {
        $lines = [];
        foreach ($new ?? [] as $key => $value) {
            $shown = self::show($key, $value);
            if ($old !== null && array_key_exists($key, $old) && $old[$key] !== $value) {
                $shown = self::show($key, $old[$key]).' → '.$shown;
            }
            $lines[] = $key.': '.$shown;
        }

        return $lines;
    }

    private static function show(int|string $key, mixed $value): string
    {
        if (is_string($value) && preg_match(self::HIDDEN_KEY, (string) $key)) {
            return '•••';
        }
        if (is_bool($value)) {
            return $value ? 'ใช่' : 'ไม่ใช่';
        }
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $k => $v) {
                $parts[] = (is_string($k) ? $k.'=' : '').self::show($k, $v);
            }
            $value = implode(', ', $parts);
        }

        return mb_strimwidth((string) $value, 0, 120, '…');
    }
}
