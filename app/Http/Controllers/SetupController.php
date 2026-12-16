<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SystemAdmin;
use App\Services\DatabaseConfigService;
use App\Services\FacilityProfileService;
use App\Services\HisAuthService;
use App\Services\HosxpSetupProbe;
use App\Services\SetupState;
use App\View\SetupSteps;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * The setup wizard (CONTEXT.md "ตัวช่วยติดตั้ง", ADR 0006). The HOSxP connection, the facility profile and the drug
 * code sets are the existing pages; this controller adds the facility-code entry, the permission check, the choice of
 * system admins and the finish.
 */
class SetupController extends Controller
{
    public function __construct(
        private SetupState $setup,
        private DatabaseConfigService $database,
        private HosxpSetupProbe $probe,
    ) {}

    public function index(Request $request): View
    {
        if (! $this->setup->mayUseWizard($request)) {
            return view('setup.code');
        }

        return view('setup.index', $this->hubData());
    }

    /** First answers with the facility behind the code, to be confirmed; the confirmation opens the wizard. */
    public function enter(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:5']], [
            'code.required' => 'กรุณากรอกรหัสสถานบริการ',
            'code.digits'   => 'รหัสสถานบริการเป็นตัวเลข 5 หลัก',
        ]);
        $code = $request->string('code')->toString();

        if (! $this->setup->acceptsHospcode($code)) {
            return back()->withInput()->withErrors(['code' => 'รหัสไม่ตรงกับสถานบริการที่ตั้งค่าไว้ในระบบนี้']);
        }

        if (! $request->boolean('confirmed')) {
            return back()->withInput()->with('foundFacility', ['hospcode' => $code] + (FacilityProfileService::lookup($code) ?? []));
        }

        $request->session()->regenerate();
        $this->setup->authorizeSession($request->session(), $code);

        return redirect()->route('setup.index');
    }

    /** Step 2: can the read-only user SELECT every table the KPIs read? */
    public function permissions(): View|RedirectResponse
    {
        if (! $this->database->hasConfig()) {
            return redirect()->route('admin.database.show')->with('info', 'ตั้งค่าการเชื่อมต่อ HOSxP ก่อน');
        }

        $access = $this->probe->tableAccess();
        $config = $this->database->getSafeConfig();
        $needed = collect($access)->where('status', '!=', 'ok')->pluck('table')->all();
        $this->setup->recordTableCheck($access !== [] && $needed === []);

        return view('setup.permissions', [
            'access'      => $access,
            'looksHosxp'  => $this->probe->looksLikeHosxp(),
            'grantSql'    => HosxpSetupProbe::grantSql($needed, $config['username'], $config['schema']),
            'missingCount' => count($needed),
        ]);
    }

    /** Step 3: pick the system admins from HOSxP's officers. */
    public function admins(): View|RedirectResponse
    {
        if (! $this->database->hasConfig()) {
            return redirect()->route('admin.database.show')->with('info', 'ตั้งค่าการเชื่อมต่อ HOSxP ก่อน');
        }

        return view('setup.admins', ['current' => SystemAdmin::orderBy('username')->get(['username', 'name'])]);
    }

    public function officers(Request $request): JsonResponse
    {
        abort_unless($this->database->hasConfig(), 409);

        try {
            return response()->json($this->probe->officers((string) $request->query('q', '')));
        } catch (Throwable $e) {
            return response()->json(['error' => $this->officerReadError($e)], 503);
        }
    }

    /** Not a permission or missing-table problem: say so, and give the technical reason so it can be reported. */
    private function unknownReadError(Throwable $e): string
    {
        Log::warning('Setup wizard: reading HOSxP officers failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

        $detail = Str::limit(trim(preg_replace('/\s+/', ' ', $e->getMessage())), 220);

        return 'อ่านรายชื่อเจ้าหน้าที่จาก HOSxP ไม่สำเร็จ (ไม่ใช่ปัญหาสิทธิ์หรือตาราง) — รายละเอียดสำหรับแจ้งผู้พัฒนา: '.$detail;
    }

    /** Thai explanation for the page: why the officer list cannot be read. Never includes the server's own message. */
    private function officerReadError(Throwable $e): string
    {
        return match (HosxpSetupProbe::classify($e)) {
            'denied'  => 'ผู้ใช้ฐานข้อมูลอ่านตาราง officer ไม่ได้ — ให้สิทธิ์ SELECT บนตารางนี้ (ดูขั้นที่ 2 ตรวจสิทธิ์ตาราง)',
            'missing' => 'ไม่พบตาราง officer — ตรวจชื่อฐานข้อมูลและ schema ที่ขั้นที่ 1',
            default   => $this->unknownReadError($e),
        };
    }

    public function saveAdmins(Request $request, HisAuthService $his): RedirectResponse
    {
        abort_unless($this->database->hasConfig(), 409);

        $data = $request->validate([
            'admins'   => ['required', 'array', 'min:1', 'max:20'],
            'admins.*' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'admins.required' => 'เลือกผู้ดูแลระบบอย่างน้อย 1 คน',
            'admins.min'      => 'เลือกผู้ดูแลระบบอย่างน้อย 1 คน',
            'password.required' => 'กรอกรหัสผ่าน HOSxP ของผู้ดูแลระบบคนแรกเพื่อยืนยันตัวตน',
        ]);

        $chosen = [];
        $errors = [];
        foreach (array_values($data['admins']) as $i => $username) {
            try {
                $officer = $this->probe->officer($username);
            } catch (Throwable $e) {
                return back()->withErrors(['admins' => $this->officerReadError($e)])->withInput(['admins' => $data['admins']]);
            }
            if ($officer === null) {
                $errors["admins.{$i}"] = "ไม่พบเจ้าหน้าที่ \"{$username}\" ใน HOSxP";
                continue;
            }
            $chosen[SystemAdmin::normalize($officer['username'])] = $officer['name'];
        }
        if ($errors !== []) {
            return back()->withErrors($errors)->withInput(['admins' => $data['admins']]);
        }

        // The first admin proves they can sign in with their own HOSxP password, so a wrong choice cannot lock everyone out.
        $first = $his->attempt(array_values($data['admins'])[0], $data['password']);
        if ($first === null) {
            return back()->withErrors(['password' => 'รหัสผ่านไม่ถูกต้อง'])->withInput(['admins' => $data['admins']]);
        }

        DB::transaction(function () use ($chosen) {
            SystemAdmin::whereNotIn('username', array_keys($chosen))->delete();
            foreach ($chosen as $username => $name) {
                SystemAdmin::updateOrCreate(['username' => $username], ['name' => $name]);
            }
        });

        Auth::login($first);
        $request->session()->regenerate();

        AuditLog::record('setup.admins', ['subject' => 'System admins', 'new_value' => ['usernames' => array_keys($chosen)]]);

        return redirect()->route('setup.index')->with('success', 'บันทึกผู้ดูแลระบบแล้ว และเข้าสู่ระบบในชื่อ '.$first->name);
    }

    public function finish(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user === null || ! Gate::forUser($user)->allows('manage-settings')) {
            return redirect()->route('setup.index')->withErrors(['finish' => 'ต้องเลือกผู้ดูแลระบบและเข้าสู่ระบบในชื่อผู้ดูแลก่อนจึงจะปิดตัวช่วยติดตั้งได้']);
        }

        $this->setup->markComplete();
        $this->setup->forgetSession($request->session());
        AuditLog::record('setup.finish', ['subject' => 'Setup wizard']);

        return redirect()->route('dashboard')->with('success', 'ตั้งค่าเสร็จแล้ว');
    }

    /** @return array<string, mixed> */
    private function hubData(): array
    {
        $steps = app(SetupSteps::class);

        return [
            'signedInAdmin' => $steps->signedInAdmin(),
            'adminCount'    => SystemAdmin::count(),
            'steps'         => $steps->all(),
        ];
    }
}
