<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Read-only list of what the app recorded in `audit_logs`: who changed what, and when. Nothing here edits or deletes. */
class HistoryController extends Controller
{
    private const TIMEZONE = 'Asia/Bangkok';

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'topic' => ['nullable', Rule::in(array_keys(AuditTrail::TOPICS))],
            'user'  => ['nullable', 'regex:/^(system|\d+)$/', function (string $attribute, mixed $value, \Closure $fail) {
                if ($value !== 'system' && ! User::whereKey($value)->exists()) {
                    $fail('ไม่พบผู้ใช้นี้');
                }
            }],
            'from'  => ['nullable', 'date_format:Y-m-d'],
            'to'    => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $logs = AuditLog::query()->with('user')->latest('created_at')->latest('id');

        if (! empty($filters['topic'])) {
            $prefixes = AuditTrail::prefixes($filters['topic']);
            $logs->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    // "_" and "%" in a prefix are literal here, not wildcards.
                    $q->orWhereRaw("action like ? escape '!'", [str_replace(['!', '_', '%'], ['!!', '!_', '!%'], $prefix).'.%']);
                }
            });
        }
        if (! empty($filters['user'])) {
            // "system": what the app recorded with nobody signed in, such as the monthly MOPH ALERT.
            $filters['user'] === 'system' ? $logs->whereNull('user_id') : $logs->where('user_id', $filters['user']);
        }
        // Whole days in Thai time, while the log keeps UTC.
        if (! empty($filters['from'])) {
            $logs->where('created_at', '>=', CarbonImmutable::parse($filters['from'], self::TIMEZONE)->startOfDay()->utc());
        }
        if (! empty($filters['to'])) {
            $logs->where('created_at', '<=', CarbonImmutable::parse($filters['to'], self::TIMEZONE)->endOfDay()->utc());
        }

        return view('admin.history.index', [
            'logs'    => $logs->paginate(50)->withQueryString(),
            'filters' => $filters + ['topic' => null, 'user' => null, 'from' => null, 'to' => null],
            'users'   => User::whereIn('id', AuditLog::query()->whereNotNull('user_id')->distinct()->select('user_id'))->orderBy('name')->get(['id', 'name']),
            'timezone' => self::TIMEZONE,
        ]);
    }
}
