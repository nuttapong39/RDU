<?php

namespace App\Http\Middleware;

use App\Services\SetupState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The wizard's routes exist only while the setup is unfinished: afterwards they are a 404. */
class SetupOpen
{
    public function __construct(private SetupState $setup) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->setup->isComplete(), 404);

        return $next($request);
    }
}
