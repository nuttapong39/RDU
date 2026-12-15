<?php

namespace App\Http\Middleware;

use App\Services\SetupState;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Until the setup wizard is finished the system is closed: guests go to the wizard, admins may go anywhere
 * (the later steps use the ordinary admin pages) and anybody else is told it is being set up. ADR 0006.
 */
class EnsureSetupComplete
{
    public function __construct(private SetupState $setup) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->isComplete()) {
            return $next($request);
        }

        if ($request->routeIs('login', 'logout', 'facility.logo', 'setup.*') || $this->setup->sessionAuthorized($request->session())) {
            return $next($request);
        }

        $user = $request->user();
        if ($user === null) {
            return redirect()->route('setup.index');
        }

        if (Gate::forUser($user)->allows('manage-settings')) {
            return $next($request);
        }

        return response()->view('setup.unavailable', [], 503);
    }

    /**
     * An app database that cannot be read at all keeps behaving as it did before the wizard: the login page still
     * opens (StatusSnapshotService copes with it) and everything else fails on its own, for lack of a session.
     */
    private function isComplete(): bool
    {
        try {
            return $this->setup->isComplete();
        } catch (QueryException) {
            return true;
        }
    }
}
