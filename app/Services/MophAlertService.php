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

                return $this->settings->lastSentFor() === $key ? null : $key;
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
        if ($result['ok']) {
            $this->settings->markSent($month);
        }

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
            $response = Http::timeout(15)->acceptJson()->asJson()->withHeaders([
                'client-key' => $keys['client_key'],
                'secret-key' => $keys['secret_key'],
            ])->post(self::ENDPOINT, ['messages' => $this->messages($test)]);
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

    /** @return array{pass: int, warning: int, fail: int, na: int} */
    public function totals(): array
    {
        $indicators = RduIndicator::active()->ordered()->get();
        $data = $this->calc->getOrCalculateMany($indicators, $this->calc->currentFiscalYear(), 0);

        return $this->calc->summarize($data->pluck('status')->all());
    }

    /** What the message says, for the page and for the message itself. */
    public function lines(?array $totals = null): array
    {
        $totals ??= $this->totals();
        $all = array_sum($totals);

        return [
            'title'   => $this->facility->profile()['name'] ?? 'โรงพยาบาล',
            'heading' => 'สรุปตัวชี้วัด RDU ปีงบประมาณ '.$this->calc->currentFiscalYear(),
            'rows'    => [
                ['ผ่านเกณฑ์', $totals['pass']], ['ใกล้เป้าหมาย', $totals['warning']],
                ['ไม่ผ่านเกณฑ์', $totals['fail']], ['ไม่มีข้อมูล', $totals['na']],
            ],
            'footer'  => 'รวม '.$all.' ตัวชี้วัด',
        ];
    }

    private function messages(bool $test): array
    {
        $lines = $this->lines();
        $text = fn (string $value, array $more = []) => ['type' => 'text', 'text' => $value, 'wrap' => true] + $more;
        $rows = array_map(fn (array $row) => [
            'type' => 'box', 'layout' => 'horizontal',
            'contents' => [$text($row[0], ['size' => 'sm', 'flex' => 3]), $text((string) $row[1], ['size' => 'sm', 'weight' => 'bold', 'align' => 'end', 'flex' => 1])],
        ], $lines['rows']);

        return [
            ['type' => 'text', 'text' => ($test ? '[ทดสอบ] ' : '').'แจ้งเตือนจาก'.$lines['title']],
            ['type' => 'flex', 'altText' => $lines['title'], 'contents' => ['type' => 'bubble', 'size' => 'mega', 'body' => [
                'type' => 'box', 'layout' => 'vertical', 'spacing' => 'md',
                'contents' => array_merge(
                    [$text($lines['title'], ['weight' => 'bold', 'size' => 'lg', 'align' => 'center']),
                        $text(($test ? '[ทดสอบ] ' : '').$lines['heading'], ['size' => 'sm', 'align' => 'center']),
                        ['type' => 'separator']],
                    $rows,
                    [['type' => 'separator'], $text($lines['footer'], ['size' => 'xs', 'color' => '#888888', 'align' => 'end'])],
                ),
            ]]],
        ];
    }
}
