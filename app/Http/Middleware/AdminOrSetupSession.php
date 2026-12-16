<?php

namespace App\Http\Middleware;

use App\Services\SetupState;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * The HOSxP connection page: a system admin, or — only while the setup is unfinished — whoever entered the
 * facility code, since no admin exists yet at that step.
 */
class AdminOrSetupSession
{
    public function __construct(private SetupState $setup) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->setup->isComplete() && $this->setup->sessionAuthorized($request->session())) {
            return $next($request);
        }

        $user = $request->user();
        if ($user === null) {
            $request->session()->reflash();

            return redirect()->guest(route('login'));
        }

        abort_unless(Gate::forUser($user)->allows('manage-settings'), 403);

        return $next($request);
    }
}
