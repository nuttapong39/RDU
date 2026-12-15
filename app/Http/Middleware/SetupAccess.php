<?php

namespace App\Http\Middleware;

use App\Services\SetupState;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/** A wizard step: open to whoever entered the one-time code, or to a signed-in system admin. */
class SetupAccess
{
    public function __construct(private SetupState $setup) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->setup->isComplete(), 404);

        $user = $request->user();
        if ($request->session()->get('setup_authorized') || ($user && Gate::forUser($user)->allows('manage-settings'))) {
            return $next($request);
        }

        return redirect()->route('setup.index');
    }
}
