<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use App\Services\HisAuthService;
use App\Services\SetupState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/** The last step of every way to sign in: start the session and open the right first page. */
trait CompletesSignIn
{
    protected function completeSignIn(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        // The wizard is still open: an admin carries on with it (ADR 0006).
        if (! app(SetupState::class)->isComplete() && Gate::forUser($user)->allows('manage-settings')) {
            return redirect()->route('setup.index');
        }

        if (! app(HisAuthService::class)->isAvailable() && Gate::forUser($user)->allows('manage-settings')) {
            return redirect()->route('admin.database.show')
                ->with('info', 'กรุณาตั้งค่าการเชื่อมต่อ HOSxP ก่อนเริ่มใช้งาน');
        }

        return redirect()->intended(route('dashboard'));
    }
}
