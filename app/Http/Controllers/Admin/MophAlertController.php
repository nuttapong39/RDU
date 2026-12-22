<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\MophAlertService;
use App\Services\MophAlertSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin page for the hospital's MOPH ALERT keys and the day and time of its monthly message. */
class MophAlertController extends Controller
{
    public function __construct(private MophAlertSettings $settings, private MophAlertService $alert) {}

    public function show(): View
    {
        $now = CarbonImmutable::now(MophAlertSettings::TIMEZONE);
        $next = $this->settings->scheduledFor($now);
        if ($next <= $now) {
            $next = $this->settings->scheduledFor($now->startOfMonth()->addMonthNoOverflow());
        }

        return view('admin.moph-alert.show', [
            'switchedOn' => $this->settings->switchedOn(),
            'saved'      => $this->settings->saved(),
            'missing'    => $this->settings->missing(),
            'day'        => $this->settings->day(),
            'time'       => $this->settings->time(),
            'logoUrl'    => $this->settings->logoUrl(),
            'lastSent'   => $this->settings->lastSentFor(),
            'next'       => $next,
            // The page must open when HOSxP cannot be read: the preview is only a convenience.
            'preview'    => rescue(fn () => $this->alert->lines(), null, false),
            'test'       => session('moph_alert_test'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled'    => ['required', 'boolean'],
            'day'        => ['required', 'in:'.implode(',', array_merge(range(1, 28), [MophAlertSettings::LAST_DAY]))],
            'time'       => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'client_key' => ['nullable', 'string', 'max:300', 'regex:/^\S+$/'],
            'secret_key' => ['nullable', 'string', 'max:300', 'regex:/^\S+$/'],
            'logo_url'   => ['nullable', 'string', 'max:1990', 'regex:~^https://\S+$~'],
        ], ['client_key.regex' => 'client-key ต้องไม่มีช่องว่าง', 'secret_key.regex' => 'secret-key ต้องไม่มีช่องว่าง',
            'logo_url.regex' => 'ที่อยู่รูปต้องขึ้นต้นด้วย https:// และไม่มีช่องว่าง']);

        $old = $this->audited();
        $this->settings->save(false, $data['day'], $data['time'], $data);   // keys first, so completeness can be judged
        $complete = $this->settings->hasKeys();
        $this->settings->save($data['enabled'] && $complete, $data['day'], $data['time'], []);
        $this->settings->saveLogoUrl((string) ($data['logo_url'] ?? ''));
        $this->settings->arm(CarbonImmutable::now());

        AuditLog::record('moph_alert.update', ['subject' => 'MOPH ALERT', 'old_value' => $old,
            'new_value' => $this->audited() + ['keys_replaced' => array_values(array_filter(MophAlertSettings::KEYS, fn ($k) => trim((string) ($data[$k] ?? '')) !== ''))]]);

        return $data['enabled'] && ! $complete
            ? redirect()->route('admin.moph-alert.show')->with('error', 'บันทึกแล้ว แต่ยังเปิดส่งไม่ได้ เพราะยังขาด '.implode(', ', $this->settings->missing()))
            : redirect()->route('admin.moph-alert.show')->with('success', 'บันทึกการตั้งค่า MOPH ALERT แล้ว');
    }

    /** Sends one real message to the group the keys belong to, marked as a test. Only an admin pressing the button does this. */
    public function test(): RedirectResponse
    {
        if (! $this->settings->hasKeys()) {
            return redirect()->route('admin.moph-alert.show')->with('error', 'กรอก client-key และ secret-key แล้วบันทึกก่อนส่งทดสอบ');
        }
        $result = $this->alert->send(test: true);
        AuditLog::record('moph_alert.test', ['subject' => 'MOPH ALERT', 'new_value' => ['ok' => $result['ok'], 'detail' => $result['detail']]]);

        return redirect()->route('admin.moph-alert.show')->with('moph_alert_test', $result);
    }

    /** What the audit log keeps: never a key, only whether one is saved. */
    private function audited(): array
    {
        return ['enabled' => $this->settings->switchedOn(), 'day' => $this->settings->day(), 'time' => $this->settings->time(),
            'keys_saved' => $this->settings->saved(), 'logo_url' => $this->settings->logoUrl()];
    }
}
