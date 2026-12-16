<?php

namespace App\Http\Middleware;

use App\Services\SetupState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The wizard's routes exist only while the setup is unfinished. Afterwards a page sends the visitor on, saying why
 * (an installer met a bare 404 and thought the system was broken); anything else is a 404.
 */
class SetupOpen
{
    public function __construct(private SetupState $setup) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->setup->isComplete()) {
            return $next($request);
        }

        abort_unless($request->isMethod('GET') && ! $request->expectsJson(), 404);

        return redirect()->route($request->user() ? 'dashboard' : 'login')
            ->with('info', 'ระบบนี้ตั้งค่าเสร็จแล้ว ตัวช่วยติดตั้งจึงปิดอยู่');
    }
}
