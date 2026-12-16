<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\ProviderIdException;
use App\Http\Controllers\Controller;
use App\Services\HisAuthService;
use App\Services\ProviderIdClient;
use App\Services\ProviderIdSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Signing in with Provider ID, offered beside the HOSxP password (CONTEXT.md: การเข้าสู่ระบบด้วย Provider ID, ADR 0008).
 * Provider ID only says who somebody is; an active HOSxP account is what lets them in.
 */
class ProviderIdLoginController extends Controller
{
    use CompletesSignIn;

    /** Session key of the accounts to pick from; the login page forgets it, as the next person may be somebody else. */
    public const CHOICES = 'provider_id.choices';

    private const CHOICE_SECONDS = 300;

    private const NO_ACCOUNT = 'ไม่พบบัญชี HOSxP ที่ใช้งานอยู่ของท่าน กรุณาเข้าสู่ระบบด้วย HOSxP หรือติดต่อผู้ดูแลระบบ';

    public function __construct(
        private ProviderIdSettings $settings,
        private ProviderIdClient $client,
        private HisAuthService $his,
    ) {}

    public function start(Request $request): RedirectResponse
    {
        $request->session()->forget(self::CHOICES);
        if (! $this->offered()) {
            return $this->back('ยังไม่เปิดให้เข้าสู่ระบบด้วย Provider ID');
        }

        // The state is kept in this host's session, so it must be made on the host that Health ID will answer to.
        if ($this->settings->registeredHost('prd') !== $request->getHost() && ! $request->has('moved')) {
            $registered = $this->settings->credentials('prd')['redirect_uri'];

            return redirect()->away(substr($registered, 0, -strlen('/callback')).'?moved=1');
        }

        return $this->client->redirect($request->session(), 'prd', ProviderIdClient::LOGIN);
    }

    /** Health ID sends the browser here, for a sign-in and for the test on the settings page alike. */
    public function callback(Request $request): RedirectResponse
    {
        $pending = $this->client->takePending($request->session(), $request->query('state'));
        $code = $request->query('code');
        $code = is_string($code) ? $code : '';

        if (($pending['purpose'] ?? null) === ProviderIdClient::TEST) {
            return $this->reportTest($pending['environment'], $code);
        }
        if (Auth::check()) {
            // An admin's test whose state was lost or ran out lands here too; say so instead of showing the dashboard.
            if ($pending === null && Gate::allows('manage-settings')) {
                return redirect()->route('admin.provider-id.show')
                    ->with('error', 'คำตอบจาก Health ID ไม่ตรงกับคำขอทดสอบ หรือหมดเวลาแล้ว กรุณากดทดสอบอีกครั้ง');
            }

            return redirect()->route('dashboard');
        }
        if ($pending === null || $code === '' || ! $this->offered()) {
            return $this->back('ยืนยันตัวตนไม่สำเร็จ กรุณาลองอีกครั้ง หรือเข้าสู่ระบบด้วย HOSxP');
        }

        try {
            $accounts = $this->his->accountsByIdHash($this->client->identify($pending['environment'], $code));
        } catch (ProviderIdException $e) {
            Log::warning($e->getMessage(), ['detail' => $e->detail]);

            return $this->back(match ($e->reason) {
                ProviderIdException::NO_PROVIDER => 'ท่านไม่มี Provider ID กรุณาเข้าสู่ระบบด้วย HOSxP',
                ProviderIdException::UNREACHABLE => 'ติดต่อระบบ Provider ID ไม่ได้ในขณะนี้ กรุณาเข้าสู่ระบบด้วย HOSxP',
                default => 'ยืนยันตัวตนไม่สำเร็จ กรุณาลองอีกครั้ง หรือเข้าสู่ระบบด้วย HOSxP',
            });
        } catch (Throwable $e) {
            report($e);

            return $this->back('อ่านรายชื่อเจ้าหน้าที่จาก HOSxP ไม่ได้ในขณะนี้ กรุณาลองอีกครั้ง');
        }

        if (count($accounts) === 1) {
            return $this->signIn($request, $accounts[0]);
        }
        if ($accounts === []) {
            return $this->back(self::NO_ACCOUNT);
        }

        $request->session()->regenerate();   // who they are is known from here on
        $request->session()->put(self::CHOICES, ['accounts' => $accounts, 'at' => now()->timestamp]);

        return redirect()->route('provider-id.choose');
    }

    public function choose(Request $request): View|RedirectResponse
    {
        $accounts = $this->choices($request);

        return $accounts === [] ? $this->back('หมดเวลาเลือกบัญชี กรุณาเข้าสู่ระบบอีกครั้ง') : view('auth.provider-id-choose', ['accounts' => $accounts]);
    }

    public function pick(Request $request): RedirectResponse
    {
        $accounts = $this->choices($request);
        if ($accounts === []) {
            return $this->back('หมดเวลาเลือกบัญชี กรุณาเข้าสู่ระบบอีกครั้ง');
        }

        $data = $request->validate(['username' => ['required', 'string', Rule::in(array_column($accounts, 'username'))]],
            ['username.*' => 'กรุณาเลือกบัญชีจากรายการ']);
        $request->session()->forget(self::CHOICES);

        return $this->signIn($request, collect($accounts)->firstWhere('username', $data['username']));
    }

    /** @param array{username: string, name: string} $account */
    private function signIn(Request $request, array $account): RedirectResponse
    {
        return $this->completeSignIn($request, $this->his->syncLocalUser($account['username'], $account['name']));
    }

    /** @return list<array{username: string, name: string}> */
    private function choices(Request $request): array
    {
        $choices = $request->session()->get(self::CHOICES);

        return is_array($choices) && now()->timestamp - $choices['at'] <= self::CHOICE_SECONDS ? $choices['accounts'] : [];
    }

    private function offered(): bool
    {
        return $this->settings->enabled() && $this->his->isAvailable();
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['provider_id' => $message]);
    }

    /** Nobody is signed in by a test; the admin who pressed the button reads how far it got. */
    private function reportTest(string $environment, string $code): RedirectResponse
    {
        if (! Gate::allows('manage-settings')) {
            return redirect()->route('login');
        }

        $result = ['environment' => $environment, 'ok' => false, 'step' => 1, 'detail' => '', 'accounts' => []];
        try {
            if ($code === '') {
                throw new ProviderIdException(1, ProviderIdException::REJECTED, 'ไม่ได้รับรหัสยืนยันจาก Health ID');
            }
            $hash = $this->client->identify($environment, $code);
            $result['step'] = 4;
            $result['accounts'] = $this->his->accountsByIdHash($hash);
            $result['ok'] = true;
        } catch (ProviderIdException $e) {
            $result['step'] = $e->step;
            $result['detail'] = $e->detail !== '' ? $e->detail : 'ติดต่อเครื่องแม่ข่ายของระบบไม่ได้';
        } catch (Throwable $e) {
            report($e);
            $result['detail'] = 'อ่านตารางเจ้าหน้าที่ใน HOSxP ไม่ได้';
        }

        return redirect()->route('admin.provider-id.show')->with('provider_id_test', $result);
    }
}
