<?php

namespace App\Services;

use App\Models\RduIndicator;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The monthly MOPH ALERT message: how many of the indicators pass, are near the target, miss it or have no data.
 * Only totals leave the hospital: no patient, no doctor, no HN and no indicator figures.
 */
class MophAlertService
{
    public const ENDPOINT = 'https://morpromt2f.moph.go.th/api/notify/send?messages=yes';

    /** A message missed because the machine was off is still sent for this long after its time. */
    public const GRACE_HOURS = 24;

    /** The pill in the card's header: the phone's own emoji, so it looks like a real capsule on every device. */
    public const CAPSULE = '💊';

    /** After a failed send the next try waits this long, so a wrong key is not sent every 5 minutes for a day. */
    public const RETRY_AFTER_MINUTES = 60;

    /** How many of the failing indicators the card names. */
    public const ATTENTION_SHOWN = 3;

    /** The system's status colours (resources/css/app.css) with a tint behind each row and the symbol drawn in its circle. */
    public const TONES = [
        'pass'    => ['label' => 'ผ่านเกณฑ์', 'symbol' => '✓', 'color' => '#059669', 'tint' => '#ecfdf5'],
        'warning' => ['label' => 'ใกล้เป้าหมาย', 'symbol' => '!', 'color' => '#d97706', 'tint' => '#fffbeb'],
        'fail'    => ['label' => 'ไม่ผ่านเกณฑ์', 'symbol' => '✕', 'color' => '#dc2626', 'tint' => '#fef2f2'],
        'na'      => ['label' => 'ไม่มีข้อมูล', 'symbol' => '–', 'color' => '#94a3b8', 'tint' => '#f1f5f9'],
    ];

    public function __construct(
        private MophAlertSettings $settings,
        private RduCalculationService $calc,
        private FacilityProfileService $facility,
    ) {}

    /** The month ("2026-12") whose message is due at $now, or null when none is, it was sent, or it is switched off. */
    public function dueMonth(CarbonImmutable $now): ?string
    {
        if (! $this->settings->switchedOn() || ! $this->settings->hasKeys()) {
            return null;
        }
        $now = $now->setTimezone(MophAlertSettings::TIMEZONE);

        // The previous month too: a message set for the last day at 23:30 may still be due after midnight.
        foreach ([$now, $now->subMonthNoOverflow()] as $month) {
            $at = $this->settings->scheduledFor($month);
            if ($now >= $at && $now < $at->addHours(self::GRACE_HOURS)) {
                $key = $at->format('Y-m');
                $armed = $this->settings->armedAt();
                $failed = $this->settings->failedAt();
                if ($this->settings->lastSentFor() === $key
                    || ($armed !== null && $at < $armed)                                          // saved after its time: not sent late
                    || ($failed !== null && $now < $failed->addMinutes(self::RETRY_AFTER_MINUTES))) { // still waiting to retry
                    return null;
                }

                return $key;
            }
        }

        return null;
    }

    /** @return array{ok: bool, detail: string} */
    public function sendDue(CarbonImmutable $now): array
    {
        $month = $this->dueMonth($now);
        if ($month === null) {
            return ['ok' => false, 'detail' => 'ยังไม่ถึงเวลาหรือส่งไปแล้ว'];
        }
        $result = $this->send();
        $result['ok'] ? $this->settings->markSent($month) : $this->settings->markFailed($now);

        return $result;
    }

    /** @return array{ok: bool, detail: string} */
    public function send(bool $test = false): array
    {
        $keys = $this->settings->keys();
        if (in_array('', $keys, true)) {
            return ['ok' => false, 'detail' => 'ยังกรอก client-key และ secret-key ไม่ครบ'];
        }
        try {
            $messages = $this->messages($test);
        } catch (\Throwable $e) {
            report($e);   // HOSxP unreachable: nothing was sent, and the cause goes to the log, not the page

            return ['ok' => false, 'detail' => 'คำนวณตัวชี้วัดไม่ได้ จึงยังไม่ส่ง (ตรวจการเชื่อมต่อฐานข้อมูล HOSxP)'];
        }
        try {
            $response = Http::timeout(15)->acceptJson()->asJson()->withHeaders([
                'client-key' => $keys['client_key'],
                'secret-key' => $keys['secret_key'],
            ])->post(self::ENDPOINT, ['messages' => $messages]);
        } catch (ConnectionException) {
            return ['ok' => false, 'detail' => 'ติดต่อ MOPH ALERT ไม่ได้ (ตรวจอินเทอร์เน็ตของเครื่อง)'];
        }

        if ($response->successful()) {
            return ['ok' => true, 'detail' => 'ส่งแล้ว (HTTP '.$response->status().')'];
        }

        // The page and the log show what the server said, cut short, and without either key in case it echoes one back.
        $said = mb_substr(trim(strip_tags($response->body())), 0, 200);

        return ['ok' => false, 'detail' => 'MOPH ALERT ปฏิเสธ (HTTP '.$response->status().') '.str_replace(array_values($keys), '***', $said)];
    }

    /** @return array{totals: array{pass: int, warning: int, fail: int, na: int}, failing: list<string>} */
    public function summary(): array
    {
        $indicators = RduIndicator::active()->ordered()->get();
        $data = $this->calc->getOrCalculateMany($indicators, $this->calc->currentFiscalYear(), 0);

        // Indicator names only (never a figure), for the ones that miss their target.
        $failing = $data->filter(fn ($row) => ($row['status'] ?? null) === 'fail')
            ->map(fn ($row) => isset($row['indicator']) ? $row['indicator']->shortName() : '')
            ->filter()->values()->all();

        return ['totals' => $this->calc->summarize($data->pluck('status')->all()), 'failing' => $failing];
    }

    /** What the message says, for the page and for the message itself. */
    public function lines(?array $summary = null): array
    {
        $summary ??= $this->summary();
        $totals = $summary['totals'];
        $all = array_sum($totals);
        $months = RduCalculationService::thaiMonthsShort();
        $today = CarbonImmutable::now(MophAlertSettings::TIMEZONE);

        return [
            'title'   => $this->facility->profile()['name'] ?? 'โรงพยาบาล',
            'heading' => 'สรุปตัวชี้วัด RDU ปีงบประมาณ '.$this->calc->currentFiscalYear(),
            'pass'    => $totals['pass'],
            'all'     => $all,
            'rows'    => array_map(fn (string $status) => ['status' => $status, 'label' => self::TONES[$status]['label'], 'count' => $totals[$status]],
                array_keys(self::TONES)),
            'attention' => array_slice($summary['failing'], 0, self::ATTENTION_SHOWN),
            'attention_more' => max(0, count($summary['failing']) - self::ATTENTION_SHOWN),
            'footer'  => 'รวม '.$all.' ตัวชี้วัด',
            'updated' => 'RDU Dashboard · ส่งเมื่อ '.$today->day.' '.$months[$today->month].' '.($today->year + 543),
            'logo'    => $this->settings->logoUrl(),
        ];
    }

    /** One Flex card, in the system's violet with the status colours; nothing but totals and indicator names. */
    private function messages(bool $test): array
    {
        $lines = $this->lines();
        $mark = $test ? '[ทดสอบ] ' : '';
        $text = fn (string $value, array $more = []) => ['type' => 'text', 'text' => $value, 'wrap' => true] + $more;
        $box = fn (array $contents, array $more = []) => ['type' => 'box', 'layout' => 'vertical', 'contents' => $contents] + $more;

        $name = $text($lines['title'], ['weight' => 'bold', 'size' => 'lg', 'color' => '#ffffff', 'flex' => 1, 'gravity' => 'center']);
        $heading = $text($mark.$lines['heading'], ['size' => 'xs', 'color' => '#ddd6fe', 'flex' => 1, 'gravity' => 'bottom']);
        // Flex cannot take an SVG, and a picture needs a public address this server does not have. The capsule is the phone's
        // own emoji, which is drawn as a realistic pill, on a translucent disc.
        $capsule = $box([$text(self::CAPSULE, ['size' => '28px', 'align' => 'center', 'gravity' => 'center', 'wrap' => false])],
            ['width' => '52px', 'height' => '52px', 'cornerRadius' => '26px', 'backgroundColor' => '#ffffff33',
                'justifyContent' => 'center', 'alignItems' => 'center', 'flex' => 0]);
        // Top row: the logo and the hospital's name. Bottom row: the heading, and the capsule in the corner.
        $head = [
            ['type' => 'box', 'layout' => 'horizontal', 'spacing' => 'md', 'alignItems' => 'center', 'contents' => array_merge(
                $lines['logo'] === '' ? [] : [['type' => 'image', 'url' => $lines['logo'], 'size' => '48px', 'aspectMode' => 'fit', 'flex' => 0]],
                [$name],
            )],
            ['type' => 'box', 'layout' => 'horizontal', 'spacing' => 'md', 'margin' => 'md', 'contents' => [$heading, $capsule]],
        ];

        // The share of each status as one bar: only the statuses that have indicators.
        $bar = array_values(array_map(
            fn (array $row) => $box([['type' => 'filler']], ['flex' => $row['count'], 'height' => '8px', 'cornerRadius' => '4px', 'backgroundColor' => self::TONES[$row['status']]['color']]),
            array_filter($lines['rows'], fn (array $row) => $row['count'] > 0),
        ));

        $rows = array_map(fn (array $row) => [
            'type' => 'box', 'layout' => 'horizontal', 'spacing' => 'md', 'alignItems' => 'center', 'margin' => 'sm',
            'paddingAll' => '10px', 'cornerRadius' => '12px', 'backgroundColor' => self::TONES[$row['status']]['tint'],
            'contents' => [
                $box([$text(self::TONES[$row['status']]['symbol'], ['size' => 'sm', 'weight' => 'bold', 'color' => '#ffffff', 'align' => 'center'])], [
                    'width' => '26px', 'height' => '26px', 'cornerRadius' => '13px', 'backgroundColor' => self::TONES[$row['status']]['color'],
                    'justifyContent' => 'center', 'alignItems' => 'center', 'flex' => 0,
                ]),
                $text($row['label'], ['size' => 'sm', 'color' => '#334155', 'flex' => 1]),
                $text((string) $row['count'], ['size' => 'lg', 'weight' => 'bold', 'color' => self::TONES[$row['status']]['color'], 'align' => 'end', 'flex' => 0]),
            ],
        ], $lines['rows']);

        $attention = $lines['attention'] === [] ? [] : array_merge(
            [['type' => 'separator', 'margin' => 'lg', 'color' => '#ede9fe'], $text('ต้องดูก่อน', ['size' => 'sm', 'weight' => 'bold', 'color' => '#b91c1c', 'margin' => 'lg'])],
            array_map(fn (string $name) => $text('• '.$name, ['size' => 'xs', 'color' => '#475569', 'margin' => 'sm']), $lines['attention']),
            $lines['attention_more'] > 0 ? [$text('และอีก '.$lines['attention_more'].' ตัวชี้วัด', ['size' => 'xs', 'color' => '#94a3b8', 'margin' => 'sm'])] : [],
        );

        $summary = $lines['title'].': ผ่านเกณฑ์ '.$lines['pass'].' จาก '.$lines['all'].' ตัวชี้วัด';

        return [['type' => 'flex', 'altText' => $mark.$summary, 'contents' => [
            'type' => 'bubble', 'size' => 'mega',
            'header' => $box($head, ['paddingAll' => '20px', 'background' => ['type' => 'linearGradient', 'angle' => '135deg', 'startColor' => '#5b2fc0', 'endColor' => '#8b5cf6']]),
            'body' => $box(array_merge(
                [['type' => 'box', 'layout' => 'baseline', 'spacing' => 'sm', 'contents' => [
                    $text((string) $lines['pass'], ['size' => '3xl', 'weight' => 'bold', 'color' => '#4c2a9c', 'flex' => 0]),
                    $text('/ '.$lines['all'].' ตัวชี้วัดผ่านเกณฑ์', ['size' => 'sm', 'color' => '#64748b', 'flex' => 1]),
                ]]],
                $bar === [] ? [] : [['type' => 'box', 'layout' => 'horizontal', 'height' => '8px', 'margin' => 'md', 'spacing' => 'xs', 'contents' => $bar]],
                $rows,
                $attention,
            ), ['paddingAll' => '20px', 'spacing' => 'none']),
            'footer' => $box([$text($lines['footer'], ['size' => 'xs', 'color' => '#64748b', 'align' => 'center']),
                $text($lines['updated'], ['size' => 'xxs', 'color' => '#94a3b8', 'align' => 'center', 'margin' => 'xs'])],
                ['paddingAll' => '12px', 'backgroundColor' => '#f5f2ff']),
        ]]];
    }
}
