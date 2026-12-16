<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\InstallationRegistryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The distributor's list of hospitals that run the system (CONTEXT.md: ทะเบียนการติดตั้ง). */
class InstallationController extends Controller
{
    public function __construct(private InstallationRegistryService $registry) {}

    public function index(Request $request): View
    {
        $data = $this->registry->hospitals($request->boolean('refresh'));
        $showHidden = $request->boolean('hidden');
        $rows = collect($data['rows']);
        $shown = $rows->reject(fn ($r) => $r['hidden']);

        return view('admin.installations.index', [
            'rows'        => ($showHidden ? $rows : $shown)->values(),
            'fetchedAt'   => $data['fetchedAt'],
            'failed'      => $data['failed'],
            'showHidden'  => $showHidden,
            'hiddenCount' => $rows->count() - $shown->count(),
            'activeCount' => $shown->where('active', true)->count(),
            'total'       => $shown->count(),
        ]);
    }

    public function visibility(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hospcode' => ['required', 'regex:/^\d{5}$/'],
            'hidden'   => ['required', 'boolean'],
        ]);
        $this->registry->setHidden($data['hospcode'], (bool) $data['hidden']);

        return back();
    }
}
