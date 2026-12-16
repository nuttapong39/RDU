<?php

namespace App\Http\Middleware;

use App\Services\SetupState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A wizard step: open to whoever entered the facility code, or to a signed-in system admin. */
class SetupAccess
{
    public function __construct(private SetupState $setup) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->setup->isComplete(), 404);

        if ($this->setup->mayUseWizard($request)) {
            return $next($request);
        }

        $request->session()->reflash();   // keep the message that explains why they are back here

        return redirect()->route('setup.index');
    }
}
