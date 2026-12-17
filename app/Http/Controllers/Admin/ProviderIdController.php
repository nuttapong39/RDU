<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ProviderIdClient;
use App\Services\ProviderIdSettings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin page for the Provider ID registration, its test and the switch for the login page's button (ADR 0008). */
class ProviderIdController extends Controller
{
    public function __construct(private ProviderIdSettings $settings) {}

    public function show(): View
    {
        $environments = [];
        foreach (ProviderIdSettings::ENVIRONMENTS as $environment) {
            $environments[$environment] = $this->settings->safe($environment)
                + ['missing' => $this->settings->missing($environment)];
        }

        return view('admin.provider-id.show', [
            'environments'    => $environments,
            'switchedOn'      => $this->settings->switchedOn(),
            'defaultRedirect' => route('provider-id.callback'),
            'test'            => session('provider_id_test'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = ['enabled' => ['required', 'boolean']];
        foreach (ProviderIdSettings::ENVIRONMENTS as $environment) {
            foreach (ProviderIdSettings::FIELDS as $field) {
                $rules["{$environment}.{$field}"] = ['nullable', 'string', 'max:500'];
            }
            $rules["{$environment}.redirect_uri"][] = $this->leadsBackHere();
        }
        $data = $request->validate($rules);

        // An incomplete set is saved all the same, only not switched on. Rejecting the form would empty the secret boxes
        // (they are never sent back), and the next try would be short of them too.
        $complete = $this->settings->isComplete($this->settings->merged('prd', $data['prd'] ?? []));
        $refused = $data['enabled'] && ! $complete;

        $old = $this->audited();
        $this->settings->save(['enabled' => $data['enabled'] && $complete] + $data);
        AuditLog::record('provider_id.update', ['subject' => 'Provider ID', 'old_value' => $old,
            'new_value' => $this->audited() + ['secrets_replaced' => $this->secretsIn($data)]]);

        return $refused
            ? redirect()->route('admin.provider-id.show')->with('error', 'บันทึกข้อมูลแล้ว แต่ยังเปิดปุ่มไม่ได้ เพราะชุดใช้งานจริง (PROD) ยังขาด '.implode(', ', $this->settings->missing('prd')))
            : redirect()->route('admin.provider-id.show')->with('success', 'บันทึกการตั้งค่า Provider ID แล้ว');
    }

    public function test(Request $request, ProviderIdClient $client): RedirectResponse
    {
        $environment = $request->validate(['environment' => ['required', Rule::in(ProviderIdSettings::ENVIRONMENTS)]])['environment'];

        if (! $this->settings->isComplete($this->settings->credentials($environment))) {
            return redirect()->route('admin.provider-id.show')->with('error', 'กรอกข้อมูลชุดนี้ให้ครบและบันทึกก่อนทดสอบ');
        }
        // The answer comes back to the registered host, where this session does not exist.
        $host = $this->settings->registeredHost($environment);
        if ($host !== $request->getHost()) {
            return redirect()->route('admin.provider-id.show')->with('error', "Redirect URI ชี้ไปที่ {$host} กรุณาเปิดระบบผ่านที่อยู่นั้นแล้วทดสอบอีกครั้ง");
        }

        return $client->redirect($request->session(), $environment, ProviderIdClient::TEST);
    }

    private function leadsBackHere(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $parts = parse_url((string) $value);
            if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || ($parts['host'] ?? '') === ''
                || isset($parts['query']) || isset($parts['fragment']) || ! str_ends_with($parts['path'] ?? '', ProviderIdSettings::CALLBACK_PATH)) {
                $fail('Redirect URI ต้องขึ้นต้นด้วย http:// หรือ https:// และลงท้ายด้วย '.ProviderIdSettings::CALLBACK_PATH);
            }
        };
    }

    /** @return list<string> the secrets typed into the form, by name: replacing one changes nothing else the log shows */
    private function secretsIn(array $data): array
    {
        $names = [];
        foreach (ProviderIdSettings::ENVIRONMENTS as $environment) {
            foreach (ProviderIdSettings::SECRETS as $secret) {
                if (trim((string) ($data[$environment][$secret] ?? '')) !== '') {
                    $names[] = "{$environment}.{$secret}";
                }
            }
        }

        return $names;
    }

    /** What the audit log keeps: never a secret, only whether one is saved. */
    private function audited(): array
    {
        return ['enabled' => $this->settings->switchedOn()]
            + array_combine(ProviderIdSettings::ENVIRONMENTS, array_map($this->settings->safe(...), ProviderIdSettings::ENVIRONMENTS));
    }
}
