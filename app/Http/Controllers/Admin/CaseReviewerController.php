<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CaseReviewer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Admin page that grants or revokes the "ผู้ทบทวนเคส" permission (CONTEXT.md, docs/adr/0009).
 * Unlike the drug code editors, admins do not hold it automatically: an admin who wants to record grants it to themself.
 */
class CaseReviewerController extends Controller
{
    public function index(): View
    {
        $users = User::orderBy('name')->get(['id', 'name', 'username']);

        return view('admin.case-reviewers.index', [
            'users'     => $users,
            'reviewers' => CaseReviewer::all()->keyBy('user_id'),
            'adminIds'  => $users->filter(fn (User $u) => Gate::forUser($u)->allows('manage-settings'))->pluck('id')->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $user = User::findOrFail($data['user_id']);

        $reviewer = CaseReviewer::firstOrCreate(['user_id' => $user->id], ['granted_by' => $request->user()->id]);
        if ($reviewer->wasRecentlyCreated) {
            AuditLog::record('case_reviewer.grant', ['subject' => "user:{$user->id}", 'new_value' => ['username' => $user->username]]);
        }

        return back()->with('success', "ให้สิทธิ์ทบทวนเคสแก่ {$user->name} แล้ว");
    }

    public function destroy(CaseReviewer $reviewer): RedirectResponse
    {
        $user = $reviewer->user;
        $reviewer->delete();
        AuditLog::record('case_reviewer.revoke', ['subject' => "user:{$reviewer->user_id}", 'old_value' => ['username' => $user?->username]]);

        return back()->with('success', 'ถอนสิทธิ์ทบทวนเคสแล้ว');
    }
}
